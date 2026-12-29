<?php

if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * bricksum: the API the Slack bot (hq base/jorani, "Out of Office") uses to act for a person.
 *
 * Upstream's /api/createleave, /api/acceptleave and /api/rejectleave trust the caller entirely: any status,
 * any duration, anybody's leave, no balance or overlap check. These endpoints take the person the bot has
 * identified (by their Slack e-mail) and apply the same rules as the web pages:
 *   - a request is made for oneself, with a leave type of one's contract, inside the contract period, with
 *     the length computed here from the days off (never taken from the caller), not overlapping another
 *     leave, within the balance when disallow_requests_without_credit is on, and always as "requested";
 *   - one cancels only one's own leave: requested → canceled, accepted → cancellation requested;
 *   - only the employee's manager or the manager's delegate decides, never on their own request, and only
 *     a requested leave (Requests::accept and ::reject).
 * Errors answer 4xx with {"error": code, "message": text}; the codes are listed in docs/rest/bricksum.md.
 * The OAuth client is still all-powerful on the upstream endpoints: the bot must not call those.
 */
class Bxapi extends MY_RestController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('leaves_model');
        $this->load->model('users_model');
        $this->load->model('types_model');
    }

    /** POST api/bx/leaves — employee, type, startdate, enddate, startdatetype, enddatetype, cause */
    public function request(): void
    {
        if (!$this->authorised()) {
            return;
        }
        $employeeId = (int) $this->input->post('employee');
        $typeId = (int) $this->input->post('type');
        $startDate = (string) $this->input->post('startdate');
        $endDate = (string) $this->input->post('enddate');
        $startType = (string) $this->input->post('startdatetype');
        $endType = (string) $this->input->post('enddatetype');
        $cause = trim(strip_tags((string) $this->input->post('cause')));

        $user = $employeeId > 0 ? $this->users_model->getUsers($employeeId) : null;
        if (empty($user) || empty($user['active'])) {
            $this->fail(404, 'unknown_employee', 'No active user with this id.');
            return;
        }
        if (!$this->validateDate($startDate) || !$this->validateDate($endDate)
            || !in_array($startType, ['Morning', 'Afternoon'], true) || !in_array($endType, ['Morning', 'Afternoon'], true)) {
            $this->fail(422, 'invalid_input', 'Dates are YYYY-MM-DD, day parts Morning or Afternoon.');
            return;
        }
        if ($endDate < $startDate || ($endDate === $startDate && $startType === 'Afternoon' && $endType === 'Morning')) {
            $this->fail(422, 'end_before_start', 'The end is before the start.');
            return;
        }

        $this->load->model('contracts_model');
        $details = $this->contracts_model->getLeaveTypesDetailsOTypesForUser($employeeId);
        if (!array_key_exists($typeId, $details->types)) {
            $this->fail(422, 'unknown_type', 'This leave type is not available to this person.');
            return;
        }

        $startEnt = '';
        $endEnt = '';
        if ($this->contracts_model->getBoundaries($employeeId, $startEnt, $endEnt, $startDate) === true
            && ($startDate < $startEnt || $endDate > $endEnt)) {
            $this->fail(422, 'outside_contract_period', 'The leave goes beyond the current contract period.');
            return;
        }

        $this->load->model('dayoffs_model');
        $type = $this->types_model->getTypes($typeId);
        $daysOff = $this->dayoffs_model->listOfDaysOffBetweenDates($employeeId, $startDate, $endDate);
        $result = $this->leaves_model->actualLengthAndDaysOff(
            $startDate, $endDate, $startType, $endType, $daysOff, (bool) ($type['deduct_days_off'] ?? false)
        );
        $duration = (float) $result['length'];
        if ($duration <= 0) {
            $this->fail(422, 'no_working_day', 'The period holds no working day.');
            return;
        }

        if ($this->leaves_model->detectOverlappingLeaves($employeeId, $startDate, $endDate, $startType, $endType)) {
            $this->fail(409, 'overlap', 'Another leave already covers part of this period.');
            return;
        }

        $credit = $this->leaves_model->getLeavesTypeBalanceForEmployee($employeeId, $type['name'], $startDate);
        $disallow = filter_var($this->config->item('disallow_requests_without_credit'), FILTER_VALIDATE_BOOLEAN);
        if ($disallow && $duration > (float) $credit) {
            $this->fail(422, 'no_credit', 'The leave is longer than the balance.', ['credit' => (float) $credit, 'duration' => $duration]);
            return;
        }

        $id = $this->leaves_model->setLeaves(
            $employeeId, $startDate, $endDate, $startType, $endType, $duration, $typeId, $cause, LMS_REQUESTED
        );
        $this->reply(201, ['id' => $id, 'status' => LMS_REQUESTED, 'duration' => $duration,
            'credit_after' => is_null($credit) ? null : (float) $credit - $duration]);
    }

    /** POST api/bx/leaves/{id}/cancel — employee */
    public function cancel(int $leaveId): void
    {
        if (!$this->authorised()) {
            return;
        }
        $leave = $this->leave($leaveId);
        if (is_null($leave)) {
            return;
        }
        if ((int) $leave['employee'] !== (int) $this->input->post('employee')) {
            $this->fail(403, 'not_owner', 'Only the employee cancels their own leave.');
            return;
        }
        if ((int) $leave['status'] === LMS_REQUESTED) {
            $status = LMS_CANCELED;
        } elseif ((int) $leave['status'] === LMS_ACCEPTED) {
            $status = LMS_CANCELLATION; // the manager still accepts the cancellation, as on the web
        } else {
            $this->fail(409, 'not_cancellable', 'Only a requested or accepted leave can be canceled.');
            return;
        }
        $this->actingAs((int) $leave['employee'], fn() => $this->leaves_model->switchStatus($leaveId, $status));
        $this->reply(200, ['id' => $leaveId, 'status' => $status]);
    }

    /** POST api/bx/leaves/{id}/decide — approver, decision (accept|reject), comment */
    public function decide(int $leaveId): void
    {
        if (!$this->authorised()) {
            return;
        }
        $leave = $this->leave($leaveId);
        if (is_null($leave)) {
            return;
        }
        $decision = (string) $this->input->post('decision');
        if (!in_array($decision, ['accept', 'reject'], true)) {
            $this->fail(422, 'invalid_input', 'decision is accept or reject.');
            return;
        }
        $approverId = (int) $this->input->post('approver');
        $employee = $this->users_model->getUsers((int) $leave['employee']);
        $this->load->model('delegations_model');
        $isManager = $approverId > 0 && (int) ($employee['manager'] ?? 0) === $approverId;
        $isDelegate = $approverId > 0 && $approverId !== (int) $leave['employee']
            && $this->delegations_model->isDelegateOfManager($approverId, isset($employee['manager']) ? (int) $employee['manager'] : null);
        // Not the web's HR shortcut: from Slack only the line of approval decides.
        if ((!$isManager && !$isDelegate) || $approverId === (int) $leave['employee']) {
            $this->fail(403, 'not_approver', 'Only the employee\'s manager or their delegate decides.');
            return;
        }
        if ((int) $leave['status'] !== LMS_REQUESTED) {
            $this->fail(409, 'not_pending', 'Only a requested leave can be decided.', ['status' => (int) $leave['status']]);
            return;
        }
        $comment = trim(strip_tags((string) $this->input->post('comment')));
        $status = $decision === 'accept' ? LMS_ACCEPTED : LMS_REJECTED;
        $this->actingAs($approverId, function () use ($leaveId, $status, $comment) {
            if ($status === LMS_REJECTED && $comment !== '') {
                $this->leaves_model->switchStatusAndComment($leaveId, $status, $comment);
            } else {
                $this->leaves_model->switchStatus($leaveId, $status);
            }
        });
        $this->reply(200, ['id' => $leaveId, 'status' => $status]);
    }

    /** GET api/bx/users/{id}/types — the leave types this person may request, with their balance */
    public function types(int $employeeId): void
    {
        if (!$this->authorised()) {
            return;
        }
        $user = $this->users_model->getUsers($employeeId);
        if (empty($user) || empty($user['active'])) {
            $this->fail(404, 'unknown_employee', 'No active user with this id.');
            return;
        }
        $this->load->model('contracts_model');
        $details = $this->contracts_model->getLeaveTypesDetailsOTypesForUser($employeeId);
        $out = [];
        foreach ($details->types as $id => $name) {
            $credit = $this->leaves_model->getLeavesTypeBalanceForEmployee($employeeId, $name);
            $out[] = ['id' => (int) $id, 'name' => $name, 'credit' => is_null($credit) ? null : (float) $credit,
                'default' => (int) $id === (int) $details->defaultType];
        }
        $this->reply(200, $out);
    }

    /** POST api/bx/balance-requests — employee, kind (carryover|advance), days, startdate, enddate, reason */
    public function balance_create(): void
    {
        if (!$this->authorised()) {
            return;
        }
        $employeeId = (int) $this->input->post('employee');
        $user = $employeeId > 0 ? $this->users_model->getUsers($employeeId) : null;
        if (empty($user) || empty($user['active'])) {
            $this->fail(404, 'unknown_employee', 'No active user with this id.');
            return;
        }
        $this->load->model('bxbalance_model');
        $r = $this->bxbalance_model->create($employeeId, (string) $this->input->post('kind'), (float) $this->input->post('days'),
            $this->input->post('startdate') ?: null, $this->input->post('enddate') ?: null, (string) $this->input->post('reason'));
        if (isset($r['error'])) {
            $this->fail(422, $r['error'], $r['message'], array_diff_key($r, ['error' => 1, 'message' => 1]));
            return;
        }
        $this->reply(201, $r);
    }

    /**
     * GET api/bx/balance-requests/feed — what the bot still has to tell: new requests for the approver and
     * decisions for the employee. Each row carries the employee's name and e-mail.
     */
    public function balance_feed(): void
    {
        if (!$this->authorised()) {
            return;
        }
        $this->load->model('bxbalance_model');
        $this->bxbalance_model->expireDrafts(); // the bot reads this every minute, so it doubles as the clock
        $approverId = $this->bxbalance_model->approverId();
        $approver = $approverId ? $this->users_model->getUsers($approverId) : null;
        $this->reply(200, [
            'approver' => $approver ? ['id' => (int) $approver['id'], 'email' => $approver['email']] : null,
            'to_approver' => $this->bxbalance_model->listing(['status' => 'pending', 'notified' => 0]),
            // decisions on the employee's requests, with the seals so the employee keeps their own copy of them
            'to_employee' => array_values(array_filter(
                $this->bxbalance_model->listing(['decision_notified' => 0]), fn($r) => in_array($r['status'], ['approved', 'rejected'], true))),
            // forms HR or the approver filled in for the employee (incl. settlement consents), waiting for their signature;
            // mark with which=sign once the employee has been told
            'to_sign' => array_values(array_filter($this->bxbalance_model->listing(['status' => 'unsigned', 'sign_notified' => 0]),
                fn($r) => !empty($r['drafted_by']))),
            // approved requests the approver revoked, for the employee (mark with which=revoke)
            'revoked' => $this->bxbalance_model->listing(['status' => 'revoked', 'revoke_notified' => 0]),
            // for the approver: settlement consents the employee answered (which=answer), and requests the employee
            // withdrew after the approver had been told of them (which=withdraw)
            'settled' => array_values(array_filter($this->bxbalance_model->listing(['kind' => 'settlement', 'answer_notified' => 0]),
                fn($r) => in_array($r['status'], ['agreed', 'declined'], true))),
            'withdrawn' => $this->bxbalance_model->listing(['status' => 'withdrawn', 'withdraw_notified' => 0, 'notified' => 1]),
            // unsigned forms to remind the employee of (which=remind); they expire EXPIRE_DAYS after creation
            'to_remind' => $this->bxbalance_model->toRemind(),
            // for the employee: a form sent to them was recalled by the approver, or expired unsigned (which=withdraw)
            'closed' => array_values(array_filter($this->bxbalance_model->listing(['withdraw_notified' => 0]),
                fn($r) => in_array($r['status'], ['recalled', 'expired'], true))),
            'expire_days' => Bxbalance_model::EXPIRE_DAYS,
            // approver DMs whose request is no longer pending: the bot removes their buttons (which=clear)
            'to_clear' => array_values(array_filter($this->bxbalance_model->listing(),
                fn($r) => !empty($r['approver_dm']) && $r['status'] !== 'pending')),
            // pending forms within DEADLINE_WARN_DAYS of the last day they can be approved, once a day (which=deadline)
            'deadline' => array_values(array_filter($this->bxbalance_model->pendingWithDeadline(),
                fn($r) => $r['days_left'] !== null && $r['days_left'] >= 0 && $r['days_left'] <= Bxbalance_model::DEADLINE_WARN_DAYS
                    && $r['deadline_notified_on'] !== Bxbalance_model::now('Y-m-d'))),
        ]);
    }

    /** POST api/bx/balance-requests/{id}/decide — approver, decision (approve|reject) */
    public function balance_decide(int $id): void
    {
        if (!$this->authorised()) {
            return;
        }
        $this->load->model('bxbalance_model');
        $approverId = (int) $this->input->post('approver');
        $r = null;
        $this->actingAs($approverId, function () use (&$r, $id, $approverId) {
            $r = $this->bxbalance_model->decide($id, $approverId, (string) $this->input->post('decision'), null, '',
                (string) $this->input->post('reason'));
        });
        if (isset($r['error'])) {
            $code = ['unknown_request' => 404, 'not_approver' => 403, 'not_pending' => 409][$r['error']] ?? 422;
            $this->fail($code, $r['error'], $r['message'], array_diff_key($r, ['error' => 1, 'message' => 1]));
            return;
        }
        $this->reply(200, ['id' => $id] + $r);
    }

    /** POST api/bx/balance-requests/{id}/notified — which (request|decision): the bot has delivered it */
    public function balance_notified(int $id): void
    {
        if (!$this->authorised()) {
            return;
        }
        $this->load->model('bxbalance_model');
        if (!$this->bxbalance_model->get($id)) {
            $this->fail(404, 'unknown_request', 'No request with this id.');
            return;
        }
        $this->bxbalance_model->markNotified($id, (string) $this->input->post('which'), (string) $this->input->post('dm'));
        $this->reply(200, ['id' => $id]);
    }

    /**
     * GET api/bx/alerts — diagnostic problems the bot has not announced yet, and who to tell. Today one kind:
     * `overlapping`, the diagnostic page's leave that spans two yearly periods (admin/diagnostic#overlapping).
     */
    public function alerts(): void
    {
        if (!$this->authorised()) {
            return;
        }
        $email = trim((string) $this->config->item('bx_alert_email')) ?: trim((string) $this->config->item('bx_balance_approver_email'));
        $to = $email === '' ? null : $this->db->select('id, email')->where('LOWER(email)', strtolower($email))->where('active', 1)->get('users')->row_array();
        $done = array_column($this->db->select('ref')->where('kind', 'overlapping')->get('bx_notified')->result_array(), 'ref');
        $rows = array_values(array_filter($this->leaves_model->detectOverlappingProblems(), fn($r) => !in_array((int) $r['id'], array_map('intval', $done), true)));
        $overlapping = array_map(fn($r) => ['id' => (int) $r['id'], 'employee' => (int) $r['employee'], 'user_label' => $r['user_label'],
            'startdate' => $r['startdate'], 'enddate' => $r['enddate'], 'status_label' => $r['status_label'], 'contract_label' => $r['contract_label']], $rows);
        $this->reply(200, ['recipient' => $to ? ['id' => (int) $to['id'], 'email' => $to['email']] : null, 'overlapping' => $overlapping]);
    }

    /** POST api/bx/alerts/notified — kind, ref: the bot has delivered that alert */
    public function alerts_notified(): void
    {
        if (!$this->authorised()) {
            return;
        }
        $kind = (string) $this->input->post('kind');
        $ref = (int) $this->input->post('ref');
        if ($kind !== 'overlapping' || $ref <= 0) {
            $this->fail(422, 'invalid_input', 'kind is overlapping, ref a leave id.');
            return;
        }
        $this->load->model('bxbalance_model');
        $this->db->query('INSERT IGNORE INTO bx_notified (kind, ref, notified_at) VALUES (?, ?, ?)', [$kind, $ref, Bxbalance_model::now()]);
        $this->reply(200, ['kind' => $kind, 'ref' => $ref]);
    }

    /**
     * The leave model takes the acting user from the session (the history row, a comment's author); an API
     * call has no login, so the person the bot acts for stands in for the length of the change only.
     */
    private function actingAs(int $userId, callable $change): void
    {
        $previous = $_SESSION['id'] ?? null;
        $_SESSION['id'] = $userId;
        try {
            $change();
        } finally {
            if (is_null($previous)) {
                unset($_SESSION['id']);
            } else {
                $_SESSION['id'] = $previous;
            }
        }
    }

    private function authorised(): bool
    {
        if (!$this->server->verifyResourceRequest(OAuth2\Request::createFromGlobals())) {
            $this->server->getResponse()->send();
            return false;
        }
        return true;
    }

    private function leave(int $leaveId): ?array
    {
        $leave = $leaveId > 0 ? $this->leaves_model->getLeaves($leaveId) : null;
        if (empty($leave['employee'])) { // getLeaves(0) is the list of all leaves
            $this->fail(404, 'unknown_leave', 'No leave with this id.');
            return null;
        }
        return $leave;
    }

    private function fail(int $status, string $code, string $message, array $extra = []): void
    {
        $this->reply($status, ['error' => $code, 'message' => $message] + $extra);
    }

    private function reply(int $status, array $body): void
    {
        $this->output->set_status_header($status)->set_content_type('application/json')->set_output(json_encode($body));
    }
}
