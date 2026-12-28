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
