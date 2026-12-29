<?php

if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * bricksum: requests to carry annual leave over (이월) or to use next year's leave early (차년도 연차 사용,
 * "선사용"), the handbook's 근무·휴가 ⑥ and ⑦ (Notion "휴가 기준 및 신청 방법", announced 2026-11-23).
 *
 * One approver for both kinds, set by BX_BALANCE_APPROVER_EMAIL (config bx_balance_approver_email). An approved
 * request becomes entitled days on the person's annual leave type (their contract's default leave type):
 *   - carryover: +days in the NEXT contract period ("[이월]"). The days left in the current period expire at
 *     its end as before, so the total is right. Jorani does not keep the rule that carried days are used
 *     first; it only matters for which days are paid out, which stays a manual step.
 *   - advance: +days in the CURRENT period, so the leave passes the balance check, and -days in the next
 *     period ("[차년도 선사용]"), the deduction ⑦ describes. At most 7 days outstanding: the sum of approved
 *     advances whose deduction period has not started. shortcut: the next leave accrual is taken as the next
 *     contract period; for someone in their first year (monthly accrual) the deduction may land early or
 *     late, and ⑧'s settlement on leaving stays manual.
 * Signed electronically (2026-12-28), replacing the paper forms in Google Drive: the employee signs the
 * agreement or application when making it (a request made from Slack waits as "unsigned" until they sign in
 * Jorani), the approver signs to approve. Each signature is a PNG data URL kept with its time and address,
 * and the document text is frozen at the employee's signature, so the detail page shows what was signed.
 * Status: unsigned → pending → approved | rejected.
 * Table bx_balance_requests (docker/bricksum/init.php creates it).
 */
class Bxbalance_model extends CI_Model
{
    public const KINDS = ['carryover', 'advance']; // what an employee asks for; 'settlement' is drafted by the approver
    public const ADVANCE_LIMIT = 7.0;
    public const REMIND_DAYS = 3;   // an unsigned form is reminded this often
    public const EXPIRE_DAYS = 14;  // and expires after this long (settlement consents do not expire)
    public const DEADLINE_WARN_DAYS = 7; // the approver is warned this many days before a pending form can no longer be approved
    public const SIGNATURE_MAX_BYTES = 300000;

    /** Korean time for the request's timestamps: the PHP process runs in UTC, and a signature's time is read by people. */
    public static function now(string $format = 'Y-m-d H:i:s'): string
    {
        return (new DateTime('now', new DateTimeZone('Asia/Seoul')))->format($format);
    }

    /** A drawn signature: a PNG data URL of sane size, or null. */
    public static function cleanSignature(?string $dataUrl): ?string
    {
        if (!is_string($dataUrl) || !str_starts_with($dataUrl, 'data:image/png;base64,')) {
            return null;
        }
        $png = base64_decode(substr($dataUrl, 22), true);
        if ($png === false || strlen($png) > self::SIGNATURE_MAX_BYTES) {
            return null;
        }
        $size = @getimagesizefromstring($png);
        if (!$size || $size[2] !== IMAGETYPE_PNG || $size[0] < 50 || $size[1] < 20 || $size[0] > 2000 || $size[1] > 1000) {
            return null;
        }
        return 'data:image/png;base64,' . base64_encode($png); // re-encoded: nothing but the decoded bytes is kept
    }

    /**
     * The document text, frozen when the request is made. Revised 2026-12-28 after the legal review
     * (reports/연차 전자서명 서면합의 효력.md): the carry-over agreement states the pay-out alternative and the
     * employee's own choice; the advance application no longer carries a wage-deduction consent (an advance,
     * open-ended consent is unlikely to hold, 대법원 2001다25184), only notice that a settlement may follow;
     * the settlement consent is its own document with the amount fixed at resignation, which can be refused.
     */
    public function document(string $kind, array $user, float $days, ?string $startdate, ?string $enddate, ?array $periods,
                             float $outstandingBefore, array $settlement = [], string $reason = ''): string
    {
        $reason = trim(strip_tags($reason));
        $reasonLine = '사유: ' . ($reason !== '' ? mb_substr($reason, 0, 500) : '(없음)');
        $name = bx_fullname($user['firstname'] ?? '', $user['lastname'] ?? '');
        $d = fn($x) => rtrim(rtrim(number_format($x, 1, '.', ''), '0'), '.') . '일';
        $won = fn($x) => number_format((int) $x) . '원';
        $today = self::now('Y-m-d');
        if ($kind === 'carryover') {
            $from = $periods ? $periods[1] : '';
            $until = $periods ? $periods[3] : '';
            return implode("\n", [
                '연차휴가 이월 합의서 (직원 핸드북 「근무·휴가」 제6항)',
                '',
                "사원 성명: $name",
                '이월 일수: ' . $d($days),
                "원래 사용기한: $from",
                "이월한 휴가의 사용기한: $until 까지",
                "합의일: $today",
                ...($reason !== '' ? [$reasonLine] : []), // carry-over needs no reason; kept only when given (e.g. a correction's '#id 수정: …')
                '',
                '1. 사원은 위 일수의 미사용 연차휴가에 대하여 사용기한이 끝난 뒤 미사용 수당을 지급받을 수 있음을 안내받았으며, '
                . '수당 대신 이월을 본인의 선택으로 정하였다. 회사는 이월을 요구하지 않았고, 이월하지 않아도 불이익은 없다.',
                '2. 이월한 휴가는 위 사용기한까지 사용할 수 있으며, 새로 발생한 휴가보다 먼저 사용한 것으로 처리한다.',
                '3. 이월한 휴가를 위 사용기한까지 사용하지 못하거나 퇴직으로 사용할 수 없게 된 경우, 회사는 남은 일수에 대한 수당을 지급한다.',
                '4. 이월하지 않은 나머지 미사용 휴가는 수당으로 지급한다.',
                '5. 사원과 회사는 회사 휴가 시스템의 전자서명으로 이 합의서에 서명하며, 서명된 문서는 위변조 방지를 위해 해시로 봉인되어 보관된다.',
            ]);
        }
        if ($kind === 'settlement') {
            return implode("\n", [
                '차년도 연차 사용분 퇴직 정산 동의서 (직원 핸드북 「근무·휴가」 제8항)',
                '',
                "사원 성명: $name",
                '퇴직일: ' . ($settlement['resign_date'] ?? ''),
                '충당되지 않은 차년도 연차 사용 일수: ' . $d($days),
                ...(!empty($settlement['daily_wage']) ? ['1일 통상임금: ' . $won($settlement['daily_wage'])] : []), // forms before 2026-12-29
                '정산 금액: ' . $won($settlement['amount'] ?? 0),
                '공제 대상: ' . ($settlement['pay_target'] ?? ''),
                "작성일: $today",
                '',
                '1. 사원은 위 일수가 퇴직 시까지 발생한 연차로 충당되지 않았고, 그 정산 금액이 위와 같음을 확인한다.',
                '2. 사원은 위 정산 금액을 위 공제 대상 임금에서 공제하는 데 자유로운 의사로 동의한다. 퇴직금(퇴직연금 포함)에서는 공제하지 않는다.',
                '3. 사원은 동의하지 않을 수 있으며, 동의하지 않아도 불이익은 없다. 이 경우 회사는 임금을 전액 지급하고, 사원은 정산 금액을 '
                . '퇴직일부터 14일 이내에 회사 계좌로 반환한다.',
                '4. 이 동의는 위 금액에 한하며, 다른 채무의 공제에 쓰지 않는다.',
            ]);
        }
        $cur = $periods ? "{$periods[0]} ~ {$periods[1]}" : '';
        $nxt = $periods ? "{$periods[2]} ~ {$periods[3]}" : '';
        return implode("\n", [
            '차년도 연차 사용 신청서 (직원 핸드북 「근무·휴가」 제7항·제8항)',
            '',
            "사원 성명: $name",
            "이번 연차 기간: $cur",
            "당겨 쓸 연차: 다음 연차 기간($nxt)에 발생할 연차",
            '이번 신청 일수: ' . $d($days) . ' (이번 연차 기간에 사용)',
            '누적 차년도 연차 사용 일수: ' . $d($outstandingBefore + $days) . ' (이번 신청 포함, 7일 한도)',
            "신청일: $today",
            $reasonLine,
            '',
            '1. 사원은 현재 사용할 수 있는 연차가 부족하여, 위 일수만큼 차년도에 발생할 연차 유급휴가를 그 발생 전에 사용하기를 신청한다. '
            . '사용한 일수는 차년도 연차가 발생하면 그만큼 차감한다.',
            '2. 사원은 차년도 연차가 발생하기 전에 퇴직하거나 실제 발생한 휴가가 사용한 일수보다 적은 상태로 퇴직하면, 충당되지 않는 일수가 '
            . '정산 대상이 됨을 안내받았다. 정산 방법(임금 공제 또는 반환)은 퇴직 시 금액을 확정한 별도의 정산 동의서로 정하며, '
            . '이 신청서는 임금 공제에 대한 동의가 아니다.',
            '3. 사원과 회사는 회사 휴가 시스템의 전자서명으로 이 신청서에 서명하며, 서명된 문서는 위변조 방지를 위해 해시로 봉인되어 보관된다.',
        ]);
    }

    /**
     * Tamper evidence: SHA-256 over the signed content in a fixed order. The employee's seal covers the request
     * and their signature; the approver's seal chains on the employee's and adds the decision and its signature.
     * verify() recomputes both, so any later edit of a sealed field shows on the detail page; the employee keeps
     * their seal value (shown on the page and sent in their Slack DM) to check the company's copy against.
     */
    public static function employeeSeal(array $r): string
    {
        $fields = ['id', 'employee', 'kind', 'days', 'startdate', 'enddate', 'daily_wage', 'amount', 'pay_target', 'resign_date',
            'document', 'employee_signature', 'employee_signed_at', 'employee_signed_ip'];
        return hash('sha256', json_encode(array_map(fn($k) => isset($r[$k]) ? (string) $r[$k] : '', $fields), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public static function approverSeal(array $r): string
    {
        $fields = ['employee_hash', 'status', 'decided_by', 'decided_at', 'approver_signature', 'approver_signed_at', 'approver_signed_ip'];
        return hash('sha256', json_encode(array_map(fn($k) => isset($r[$k]) ? (string) $r[$k] : '', $fields), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public static function revokeSeal(array $r): string
    {
        $fields = ['approver_hash', 'status', 'revoked_by', 'revoked_at', 'revoke_reason'];
        return hash('sha256', json_encode(array_map(fn($k) => isset($r[$k]) ? (string) $r[$k] : '', $fields), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** ['employee' => true|false|null, 'approver' => …, 'revoke' => …]: null where there is nothing sealed yet. */
    public function verify(array $r): array
    {
        $out = ['employee' => null, 'approver' => null, 'revoke' => null];
        if (!empty($r['revoke_hash'])) {
            $out['revoke'] = hash_equals($r['revoke_hash'], self::revokeSeal($r));
        }
        if (!empty($r['employee_hash'])) {
            $out['employee'] = hash_equals($r['employee_hash'], self::employeeSeal($r));
        }
        if (!empty($r['approver_hash'])) {
            // A revoke changes the status after the approval was sealed: check that seal as it was made.
            $sealed = !empty($r['revoke_hash']) && $r['status'] === 'revoked' ? ['status' => 'approved'] + $r : $r;
            $out['approver'] = hash_equals($r['approver_hash'], self::approverSeal($sealed));
        }
        return $out;
    }

    private function sealEmployee(int $id): void
    {
        $r = $this->get($id);
        $this->db->where('id', $id)->update('bx_balance_requests', ['employee_hash' => self::employeeSeal($r)]);
    }

    private function sealApprover(int $id): void
    {
        $r = $this->get($id);
        $this->db->where('id', $id)->update('bx_balance_requests', ['approver_hash' => self::approverSeal($r)]);
    }

    public function approverId(): ?int
    {
        $email = trim((string) $this->config->item('bx_balance_approver_email'));
        if ($email === '') {
            return null;
        }
        $row = $this->db->select('id')->where('LOWER(email)', strtolower($email))->where('active', 1)->get('users')->row_array();
        return $row ? (int) $row['id'] : null;
    }

    /**
     * [current period start, end, next period start, end] for this person on $refDate. Leave is granted from the
     * hire date (handbook ⑬, operator 2026-12-28): a period runs from a hire anniversary for one year. Without a
     * hire date, the contract's yearly period as before; null when neither exists.
     */
    public function periods(int $employeeId, ?string $refDate = null): ?array
    {
        $ref = new DateTime($refDate ?? self::now('Y-m-d'));
        $user = $this->db->select('datehired')->where('id', $employeeId)->get('users')->row_array();
        if (!empty($user['datehired']) && $user['datehired'] !== '0000-00-00') {
            $hired = new DateTime($user['datehired']);
            $start = clone $hired;
            while ((clone $start)->modify('+1 year') <= $ref) {
                $start->modify('+1 year');
            }
            $end = (clone $start)->modify('+1 year')->modify('-1 day');
            $nextStart = (clone $start)->modify('+1 year');
            $nextEnd = (clone $start)->modify('+2 years')->modify('-1 day');
            return [$start->format('Y-m-d'), $end->format('Y-m-d'), $nextStart->format('Y-m-d'), $nextEnd->format('Y-m-d')];
        }
        $this->load->model('contracts_model');
        $start = '';
        $end = '';
        if ($this->contracts_model->getBoundaries($employeeId, $start, $end, $ref->format('Y-m-d')) !== true) {
            return null;
        }
        $next = fn(string $d) => (new DateTime($d))->modify('+1 year')->format('Y-m-d');
        return [$start, $end, $next($start), $next($end)];
    }

    public function annualType(int $employeeId): array
    {
        $this->load->model('contracts_model');
        $details = $this->contracts_model->getLeaveTypesDetailsOTypesForUser($employeeId);
        $id = (int) $details->defaultType;
        return [$id, $details->types[$id] ?? ''];
    }

    /** Approved advance days whose deduction has not started yet (the ⑦ limit counts these). */
    public function outstandingAdvance(int $employeeId): float
    {
        $pending = $this->db->select_sum('days')->where('employee', $employeeId)->where('kind', 'advance')
            ->where_in('status', ['unsigned', 'pending'])->get('bx_balance_requests')->row_array();
        return $this->approvedAdvance($employeeId) + (float) ($pending['days'] ?? 0);
    }

    /** Approved advance days not yet deducted, without requests still in progress (the figure a signed form states). */
    public function approvedAdvance(int $employeeId): float
    {
        $row = $this->db->select_sum('days')->where('employee', $employeeId)->where('kind', 'advance')
            ->where('status', 'approved')->where('deduct_from >', self::now('Y-m-d'))->get('bx_balance_requests')->row_array();
        return (float) ($row['days'] ?? 0);
    }

    /** Advance days added to the period starting $periodStart (they are next year's leave, so not carry-over material). */
    public function advancedIn(int $employeeId, string $periodStart): float
    {
        $row = $this->db->select_sum('days')->where('employee', $employeeId)->where('startdate', $periodStart)
            ->like('description', '[차년도 선사용] ', 'after')->get('entitleddays')->row_array();
        return (float) ($row['days'] ?? 0);
    }

    /** Carry-over days of the period starting $periodStart in the given statuses, without request $exceptId. */
    public function carriedOver(int $employeeId, string $periodStart, array $statuses, int $exceptId = 0): float
    {
        $row = $this->db->select_sum('days')->where('employee', $employeeId)->where('kind', 'carryover')
            ->where_in('status', $statuses)->where('created_at >=', $periodStart . ' 00:00:00')->where('id !=', $exceptId)
            ->get('bx_balance_requests')->row_array();
        return (float) ($row['days'] ?? 0);
    }

    /**
     * How many days can still be carried over: the balance, less advance days (next year's leave cannot be carried
     * into next year) and less carry-overs still in progress. An approved carry-over has already left the balance
     * (decide() writes −N on this period), so only unsigned and pending ones are subtracted here.
     */
    public function carryable(int $employeeId, array $periods, int $exceptId = 0): float
    {
        [, $typeName] = $this->annualType($employeeId);
        $this->load->model('leaves_model');
        return max(0.0, (float) $this->leaves_model->getLeavesTypeBalanceForEmployee($employeeId, $typeName)
            - $this->advancedIn($employeeId, $periods[0]) - $this->carriedOver($employeeId, $periods[0], ['unsigned', 'pending'], $exceptId));
    }

    /**
     * Validate and store a request. Returns ['id' => int] or ['error' => code, 'message' => text, ...].
     */
    public function create(int $employeeId, string $kind, float $days, ?string $startdate, ?string $enddate, string $reason,
                           ?string $signature = null, string $ip = '', ?int $draftedBy = null): array
    {
        if (!in_array($kind, self::KINDS, true)) {
            return ['error' => 'invalid_input', 'message' => 'kind is carryover or advance.'];
        }
        if ($days <= 0 || fmod($days * 2, 1.0) !== 0.0) {
            return ['error' => 'invalid_input', 'message' => 'days is a positive multiple of 0.5.'];
        }
        $periods = $this->periods($employeeId);
        if ($periods === null) {
            return ['error' => 'no_contract', 'message' => 'The person has no contract.'];
        }
        [$typeId, $typeName] = $this->annualType($employeeId);
        $this->load->model('leaves_model');
        $credit = (float) $this->leaves_model->getLeavesTypeBalanceForEmployee($employeeId, $typeName);
        if ($kind === 'carryover') {
            $credit = $this->carryable($employeeId, $periods);
            if ($days > $credit) {
                return ['error' => 'exceeds_balance', 'message' => 'Only unused days can be carried over.', 'credit' => $credit];
            }
            $startdate = $enddate = null;
        } else {
            $outstanding = $this->outstandingAdvance($employeeId);
            if ($outstanding + $days > self::ADVANCE_LIMIT) {
                return ['error' => 'advance_limit', 'message' => 'Next year\'s leave used early is limited to 7 days in total.',
                    'outstanding' => $outstanding, 'limit' => self::ADVANCE_LIMIT];
            }
            $startdate = $enddate = null; // the form asks only for days (operator 2026-12-28); leave is booked as usual
            foreach ([$startdate, $enddate] as $d) {
                if ($d !== null && $d !== '' && !DateTime::createFromFormat('Y-m-d', $d)) {
                    return ['error' => 'invalid_input', 'message' => 'Dates are YYYY-MM-DD.'];
                }
            }
            $startdate = $startdate ?: null;
            $enddate = $enddate ?: $startdate;
        }
        $signed = null;
        if ($signature !== null && $signature !== '') {
            $signed = self::cleanSignature($signature);
            if ($signed === null) {
                return ['error' => 'invalid_signature', 'message' => 'The signature is not a usable PNG drawing.'];
            }
        }
        $user = $this->db->where('id', $employeeId)->get('users')->row_array();
        $outstandingBefore = $kind === 'advance' ? $this->approvedAdvance($employeeId) : 0.0; // approved only: drafts are not "used"
        $row = [
            'employee' => $employeeId, 'kind' => $kind, 'days' => $days, 'startdate' => $startdate, 'enddate' => $enddate,
            'reason' => mb_substr(trim(strip_tags($reason)), 0, 500), 'status' => $signed ? 'pending' : 'unsigned',
            'created_at' => self::now(),
            'document' => $this->document($kind, $user, $days, $startdate, $enddate, $periods, $outstandingBefore, [], $reason),
            'drafted_by' => $draftedBy,
        ];
        if ($signed) {
            $row += ['employee_signature' => $signed, 'employee_signed_at' => self::now(), 'employee_signed_ip' => substr($ip, 0, 45)];
        }
        $this->db->insert('bx_balance_requests', $row);
        $newId = (int) $this->db->insert_id();
        if ($signed) {
            $this->sealEmployee($newId);
        }
        return ['id' => $newId, 'credit' => $credit, 'status' => $row['status']];
    }

    /**
     * The approver or HR drafts a settlement consent for a leaving employee, with the amount fixed: the days not
     * covered, the daily ordinary wage and what pay it would come out of. The employee signs it (agreed) or
     * declines it (repayment instead); neither changes entitled days.
     */
    public function createSettlement(int $authorId, int $employeeId, float $days, int $amount, string $resignDate, string $payTarget): array
    {
        if ($authorId !== $this->approverId()) {
            return ['error' => 'not_approver', 'message' => 'Only the approver drafts a settlement consent.'];
        }
        // The approver writes the amount (operator 2026-12-29); it is not computed from a daily wage.
        $date = DateTime::createFromFormat('Y-m-d', $resignDate);
        if ($days <= 0 || fmod($days * 2, 1.0) !== 0.0 || $amount <= 0 || !$date || $date->format('Y-m-d') !== $resignDate) {
            return ['error' => 'invalid_settlement', 'message' => 'days (0.5 steps), the amount and a real resignation date are required.'];
        }
        $user = $this->db->where('id', $employeeId)->get('users')->row_array();
        if (!$user) {
            return ['error' => 'unknown_employee', 'message' => 'No user with this id.'];
        }
        $advanced = $this->settleable($employeeId);
        if ($days > $advanced) { // nothing to settle beyond the approved advance days, less consents already sent
            return ['error' => 'no_advance', 'message' => 'More days than the approved advance not yet deducted.', 'advanced' => $advanced];
        }
        $payTarget = mb_substr(trim(strip_tags($payTarget)), 0, 100) ?: '퇴직월 급여';
        $settlement = ['amount' => $amount, 'pay_target' => $payTarget, 'resign_date' => $resignDate];
        $this->db->insert('bx_balance_requests', [
            'employee' => $employeeId, 'kind' => 'settlement', 'days' => $days, 'reason' => '', 'status' => 'unsigned',
            'created_at' => self::now(), 'amount' => $amount, 'pay_target' => $payTarget,
            'resign_date' => $resignDate, 'drafted_by' => $authorId,
            'document' => $this->document('settlement', $user, $days, null, null, null, 0.0, $settlement),
        ]);
        return ['id' => (int) $this->db->insert_id(), 'status' => 'unsigned', 'amount' => $amount];
    }

    /**
     * Advance days a settlement consent can still cover: every approved advance (also after its deduction began —
     * handbook ⑧ covers leaving with less accrued than used), less consents waiting for an answer or agreed.
     */
    public function settleable(int $employeeId): float
    {
        $sum = fn(string $kind, array $statuses) => (float) ($this->db->select_sum('days')->where('employee', $employeeId)
            ->where('kind', $kind)->where_in('status', $statuses)->get('bx_balance_requests')->row_array()['days'] ?? 0);
        return max(0.0, $sum('advance', ['approved']) - $sum('settlement', ['unsigned', 'agreed']));
    }

    /** The employee declines a settlement consent: the company pays in full and asks for repayment. */
    public function declineSettlement(int $id, int $employeeId): array
    {
        $req = $this->get($id);
        if (!$req || $req['kind'] !== 'settlement') {
            return ['error' => 'unknown_request', 'message' => 'No settlement consent with this id.'];
        }
        if ((int) $req['employee'] !== $employeeId) {
            return ['error' => 'not_owner', 'message' => 'Only the employee answers their own consent.'];
        }
        if ($req['status'] !== 'unsigned') {
            return ['error' => 'not_unsigned', 'message' => 'Already answered.', 'status' => $req['status']];
        }
        $this->db->where('id', $id)->update('bx_balance_requests', ['status' => 'declined', 'decided_at' => self::now(), 'decided_by' => $employeeId]);
        return ['status' => 'declined'];
    }

    /** The approver takes back a form they sent (a settlement consent or a corrected form) before the employee answers. */
    public function recall(int $id, int $approverId): array
    {
        $req = $this->get($id);
        if (!$req) {
            return ['error' => 'unknown_request', 'message' => 'No request with this id.'];
        }
        if ($approverId <= 0 || $approverId !== $this->approverId()) {
            return ['error' => 'not_approver', 'message' => 'Only the approver recalls a form.'];
        }
        $this->db->where('id', $id)->where('status', 'unsigned')->where('drafted_by IS NOT NULL', null, false)
            ->update('bx_balance_requests', ['status' => 'recalled', 'decided_at' => self::now(), 'decided_by' => $approverId]);
        if ($this->db->affected_rows() !== 1) {
            return ['error' => 'not_recallable', 'message' => 'Already answered, or not a form the approver sent.', 'status' => $req['status']];
        }
        return ['status' => 'recalled'];
    }

    /** Unsigned carry-over/advance forms older than EXPIRE_DAYS stop holding the advance limit (status expired). */
    public function expireDrafts(): int
    {
        $this->db->where('status', 'unsigned')->where_in('kind', self::KINDS)
            ->where('created_at <', date('Y-m-d H:i:s', strtotime(self::now()) - self::EXPIRE_DAYS * 86400))
            ->update('bx_balance_requests', ['status' => 'expired', 'decided_at' => self::now()]);
        return $this->db->affected_rows();
    }

    /** Unsigned forms whose last notice (creation or reminder) is REMIND_DAYS old: the bot reminds the employee. */
    public function toRemind(): array
    {
        $before = date('Y-m-d H:i:s', strtotime(self::now()) - self::REMIND_DAYS * 86400);
        return array_values(array_filter($this->listing(['status' => 'unsigned']),
            fn($r) => ($r['sign_reminded_at'] ?: $r['created_at']) < $before));
    }

    /** How many documents wait for this employee's own signature. */
    public function toSignCount(int $employeeId): int
    {
        return (int) $this->db->where('employee', $employeeId)->where('status', 'unsigned')->count_all_results('bx_balance_requests');
    }

    /** The employee withdraws their own carry-over or advance request before it is decided (unsigned or pending). */
    public function withdraw(int $id, int $employeeId): array
    {
        $req = $this->get($id);
        if (!$req || $req['kind'] === 'settlement') {
            return ['error' => 'unknown_request', 'message' => 'No such request.'];
        }
        if ((int) $req['employee'] !== $employeeId) {
            return ['error' => 'not_owner', 'message' => 'Only the employee withdraws their own request.'];
        }
        // The status in the WHERE keeps a withdrawal from overwriting an approval that landed in between.
        $this->db->where('id', $id)->where_in('status', ['unsigned', 'pending'])
            ->update('bx_balance_requests', ['status' => 'withdrawn', 'decided_at' => self::now(), 'decided_by' => $employeeId]);
        if ($this->db->affected_rows() !== 1) {
            return ['error' => 'not_pending', 'message' => 'Already decided.', 'status' => $req['status']];
        }
        return ['status' => 'withdrawn'];
    }

    /**
     * Pending requests with the last day they can be approved (the end of the leave period they were signed in)
     * and the days left until then; 'days_left' is null when the period is unknown.
     */
    public function pendingWithDeadline(): array
    {
        $today = new DateTime(self::now('Y-m-d'));
        return array_map(function ($r) use ($today) {
            $p = $this->periods((int) $r['employee'], substr((string) $r['created_at'], 0, 10));
            $r['deadline'] = $p[1] ?? null;
            $r['days_left'] = $p ? (int) $today->diff(new DateTime($p[1]))->format('%r%a') : null;
            return $r;
        }, $this->listing(['status' => 'pending']));
    }

    /** How many requests wait for this person's approval signature (0 unless they are the approver). */
    public function pendingFor(int $userId): int
    {
        return $this->approverId() === $userId ? (int) $this->db->where('status', 'pending')->count_all_results('bx_balance_requests') : 0;
    }

    /** The employee signs a request made without a signature (from Slack). */
    public function sign(int $id, int $employeeId, ?string $signature, string $ip = ''): array
    {
        $req = $this->get($id);
        if (!$req) {
            return ['error' => 'unknown_request', 'message' => 'No request with this id.'];
        }
        if ((int) $req['employee'] !== $employeeId) {
            return ['error' => 'not_owner', 'message' => 'Only the employee signs their own request.'];
        }
        if ($req['status'] !== 'unsigned') {
            return ['error' => 'not_unsigned', 'message' => 'Already signed.', 'status' => $req['status']];
        }
        $signed = self::cleanSignature($signature);
        if ($signed === null) {
            return ['error' => 'invalid_signature', 'message' => 'The signature is not a usable PNG drawing.'];
        }
        $next = $req['kind'] === 'settlement' ? 'agreed' : 'pending'; // a settlement consent needs no approval
        $this->db->where('id', $id)->update('bx_balance_requests', ['status' => $next, 'employee_signature' => $signed,
            'employee_signed_at' => self::now(), 'employee_signed_ip' => substr($ip, 0, 45)]);
        $this->sealEmployee($id);
        if ($next === 'agreed') {
            $this->db->where('id', $id)->update('bx_balance_requests', ['decided_at' => self::now(), 'decided_by' => $employeeId]);
        }
        return ['status' => $next];
    }

    public function get(int $id): ?array
    {
        return $this->db->where('id', $id)->get('bx_balance_requests')->row_array() ?: null;
    }

    /** Rows with the employee's name, newest first; without the signature images (the detail page loads those). */
    public function listing(array $where = [], int $limit = 200): array
    {
        $this->db->select('r.id, r.employee, r.kind, r.days, r.startdate, r.enddate, r.reason, r.status, r.created_at, r.decided_at, r.decided_by,'
            . ' r.deduct_from, r.notified, r.decision_notified, r.employee_signed_at, r.approver_signed_at, r.employee_hash, r.approver_hash,'
            . ' r.amount, r.drafted_by, r.sign_notified, r.revoked_at, r.revoke_reason, r.revoke_hash, r.revoke_notified, r.replaces,'
            . ' r.reject_reason, r.sign_reminded_at, r.answer_notified, r.withdraw_notified, r.approver_dm, r.deadline_notified_on,'
            . ' u.firstname, u.lastname, u.email')
            ->from('bx_balance_requests r')
            ->join('users u', 'u.id = r.employee')->order_by('r.id', 'desc')->limit($limit);
        foreach ($where as $k => $v) {
            $this->db->where('r.' . $k, $v);
        }
        return $this->db->get()->result_array();
    }

    /**
     * The approver accepts or rejects a pending request. Returns ['status' => ...] or ['error' => ...].
     */
    public function decide(int $id, int $approverId, string $decision, ?string $signature = null, string $ip = '', string $reason = ''): array
    {
        $req = $this->get($id);
        if (!$req) {
            return ['error' => 'unknown_request', 'message' => 'No request with this id.'];
        }
        if ($approverId <= 0 || $approverId !== $this->approverId()) {
            return ['error' => 'not_approver', 'message' => 'Only the configured approver decides these requests.'];
        }
        // The approver may decide their own request: the CEO delegated the company's signature to them
        // (handbook 제12항, operator decision 2026-12-28), so both signatures on such a document are theirs.
        if ($req['kind'] === 'settlement') {
            return ['error' => 'not_pending', 'message' => 'A settlement consent is answered by the employee.', 'status' => $req['status']];
        }
        if ($req['status'] !== 'pending') {
            return ['error' => 'not_pending', 'message' => $req['status'] === 'unsigned' ? 'The employee has not signed yet.' : 'Already decided.', 'status' => $req['status']];
        }
        if (!in_array($decision, ['approve', 'reject'], true)) {
            return ['error' => 'invalid_input', 'message' => 'decision is approve or reject.'];
        }
        $reason = mb_substr(trim(strip_tags($reason)), 0, 500);
        if ($decision === 'reject' && $reason === '') {
            return ['error' => 'reason_required', 'message' => 'A rejection needs a reason.'];
        }
        $signedPeriods = $this->periods((int) $req['employee'], substr((string) $req['created_at'], 0, 10));
        if ($decision === 'approve' && $signedPeriods !== null && self::now('Y-m-d') > $signedPeriods[1]) {
            // The form names the period it was signed in; once that is over the days would land in a finished year.
            return ['error' => 'period_ended', 'message' => 'The leave period this form was signed for has ended; reject it and ask for a new one.'];
        }
        $approverSignature = null;
        if ($decision === 'approve') {
            $approverSignature = self::cleanSignature($signature);
            if ($approverSignature === null) {
                return ['error' => 'signature_required', 'message' => 'Approval needs the approver\'s signature (sign in Jorani).'];
            }
        }
        $employeeId = (int) $req['employee'];
        $update = ['status' => $decision === 'approve' ? 'approved' : 'rejected', 'decided_at' => self::now(), 'decided_by' => $approverId];
        if ($decision === 'reject') {
            $update['reject_reason'] = $reason;
        }
        if ($approverSignature) {
            $update += ['approver_signature' => $approverSignature, 'approver_signed_at' => self::now(), 'approver_signed_ip' => substr($ip, 0, 45)];
        }
        $this->db->trans_start();
        // Only while still pending: a withdrawal (or a second click) that landed in between must win.
        $this->db->where('id', $id)->where('status', 'pending')->update('bx_balance_requests', $update);
        if ($this->db->affected_rows() !== 1) {
            $this->db->trans_complete();
            return ['error' => 'not_pending', 'message' => 'Already decided.'];
        }
        if ($decision === 'approve') {
            // The periods the employee signed for (the document names them), not the ones of the approval day:
            // an approval after a hire anniversary must not move the days by a year.
            $periods = $this->periods($employeeId, substr((string) $req['created_at'], 0, 10));
            if ($periods === null) {
                $this->db->trans_rollback();
                return ['error' => 'no_contract', 'message' => 'The person has no contract.'];
            }
            [$curStart, $curEnd, $nextStart, $nextEnd] = $periods;
            [$typeId, $typeName] = $this->annualType($employeeId);
            $days = (float) $req['days'];
            if ($req['kind'] === 'carryover') {
                $this->load->model('leaves_model');
                $credit = (float) $this->leaves_model->getLeavesTypeBalanceForEmployee($employeeId, $typeName)
                    - $this->advancedIn($employeeId, $curStart);
                if ($days > $credit) { // leave was used, or another carry-over approved, since the employee signed
                    $this->db->trans_rollback();
                    return ['error' => 'exceeds_balance', 'message' => 'Fewer unused days are left than this form carries over.', 'credit' => max(0.0, $credit)];
                }
            }
            $note = sprintf('#%d %s', $id, self::now('Y-m-d'));
            $row = fn(string $s, string $e, float $d, string $label) => $this->db->insert('entitleddays', [
                'employee' => $employeeId, 'contract' => null, 'overtime' => 0, 'startdate' => $s, 'enddate' => $e,
                'type' => $typeId, 'days' => $d, 'description' => "$label $note",
            ]);
            if ($req['kind'] === 'carryover') {
                // The days leave this period as they enter the next, so they cannot also be taken as leave now.
                $row($curStart, $curEnd, -$days, '[이월 차감]');
                $row($nextStart, $nextEnd, $days, '[이월]');
            } else {
                $row($curStart, $curEnd, $days, '[차년도 선사용]');
                $row($nextStart, $nextEnd, -$days, '[차년도 선사용 차감]');
                $update['deduct_from'] = $nextStart;
            }
        }
        if (isset($update['deduct_from'])) {
            $this->db->where('id', $id)->update('bx_balance_requests', ['deduct_from' => $update['deduct_from']]);
        }
        $this->sealApprover($id);
        $this->db->trans_complete();
        return ['status' => $update['status']];
    }

    /**
     * The approver revokes an approved carry-over or advance: the entitled-day rows that approval wrote (tagged
     * "#<id> " in their description) are deleted, the request becomes "revoked" with who/when/why, and a third
     * seal chains on the approval's. A correction is a revoke plus a new form for the employee to sign
     * (Balance::correct), because the signed text changes.
     */
    /**
     * What revoking $req would do to leave already booked. The request added days to one period (an advance: the
     * period it was signed in; a carry-over: the next one). If removing them leaves that period short, leave of
     * the annual type that has not started yet is cancelled, latest first, until the balance is not negative.
     * Leave that has started cannot be cancelled, so a shortage it causes blocks the revoke.
     * Returns ['short' => days, 'leaves' => rows to cancel, 'blocked' => bool].
     */
    public function revokePlan(array $req): array
    {
        $employeeId = (int) $req['employee'];
        $periods = $this->periods($employeeId, substr((string) $req['created_at'], 0, 10));
        if ($periods === null) {
            return ['short' => 0.0, 'leaves' => [], 'blocked' => false];
        }
        [$start, $end] = $req['kind'] === 'carryover' ? [$periods[2], $periods[3]] : [$periods[0], $periods[1]];
        [$typeId, $typeName] = $this->annualType($employeeId);
        $today = self::now('Y-m-d');
        $this->load->model('leaves_model');
        $balance = (float) $this->leaves_model->getLeavesTypeBalanceForEmployee($employeeId, $typeName, min(max($today, $start), $end));
        // Leave Jorani counts in this period: it lies wholly inside it (a leave across the period end is counted in
        // neither, so cancelling it frees nothing). Requested leave is not in the balance yet but was asked for
        // against these days; a cancellation request (5) still counts as taken and cannot be cancelled here.
        $leaves = $this->db->select('id, startdate, enddate, duration, status')->where('employee', $employeeId)->where('type', $typeId)
            ->where_in('status', [LMS_REQUESTED, LMS_ACCEPTED, LMS_CANCELLATION])->where('startdate >=', $start)->where('enddate <=', $end)
            ->order_by('startdate', 'desc')->get('leaves')->result_array();
        $requested = array_sum(array_map(fn($l) => (int) $l['status'] === LMS_REQUESTED ? (float) $l['duration'] : 0.0, $leaves));
        $booked = array_sum(array_map(fn($l) => (float) $l['duration'], $leaves));
        // Only a shortage that leave caused matters: a period that is short for another reason (next year's grant
        // not entered yet, an advance deduction) must not block a revoke.
        $short = min((float) $req['days'] - ($balance - $requested), $booked);
        // Not started yet, requested before accepted, latest first.
        $future = array_values(array_filter($leaves, fn($l) => $l['startdate'] > $today && (int) $l['status'] !== LMS_CANCELLATION));
        usort($future, fn($a, $b) => [(int) $a['status'], $b['startdate']] <=> [(int) $b['status'], $a['startdate']]);
        $cancel = [];
        foreach ($future as $leave) {
            if ($short <= 0) {
                break;
            }
            $cancel[] = $leave;
            $short -= (float) $leave['duration'];
        }
        return ['short' => max(0.0, $short), 'leaves' => $cancel, 'blocked' => $short > 0];
    }

    public function revoke(int $id, int $approverId, string $reason): array
    {
        $req = $this->get($id);
        if (!$req) {
            return ['error' => 'unknown_request', 'message' => 'No request with this id.'];
        }
        if ($approverId <= 0 || $approverId !== $this->approverId()) {
            return ['error' => 'not_approver', 'message' => 'Only the configured approver revokes.'];
        }
        if ($req['status'] !== 'approved' || !in_array($req['kind'], self::KINDS, true)) {
            return ['error' => 'not_approved', 'message' => 'Only an approved carry-over or advance can be revoked.', 'status' => $req['status']];
        }
        $reason = mb_substr(trim(strip_tags($reason)), 0, 500);
        if ($reason === '') {
            return ['error' => 'reason_required', 'message' => 'A reason is required.'];
        }
        $plan = $this->revokePlan($req);
        if ($plan['blocked']) {
            return ['error' => 'used_already', 'message' => 'The days were already used by leave that has started.', 'short' => $plan['short']];
        }
        if ($plan['leaves']) { // sealed with the reason, so the record says which leave went with it
            $list = array_map(fn($l) => $l['startdate'] . '~' . $l['enddate'] . ' ('
                . rtrim(rtrim(number_format((float) $l['duration'], 1, '.', ''), '0'), '.') . '일)', $plan['leaves']);
            $shown = array_slice($list, 0, 8); // the column holds 500 characters; say how many more rather than cut one in half
            $reason = mb_substr($reason, 0, 200) . ' / 함께 취소된 휴가: ' . implode(', ', $shown)
                . (count($list) > 8 ? ' 외 ' . (count($list) - 8) . '건' : '');
        }
        $this->db->trans_start();
        foreach ($plan['leaves'] as $leave) { // Jorani's own status change, so the leave's history records it
            $this->leaves_model->switchStatus((int) $leave['id'], LMS_CANCELED);
        }
        $this->db->where('employee', (int) $req['employee'])->like('description', '#' . $id . ' ', 'both')->delete('entitleddays');
        $removed = $this->db->affected_rows();
        $this->db->where('id', $id)->update('bx_balance_requests', ['status' => 'revoked', 'revoked_at' => self::now(),
            'revoked_by' => $approverId, 'revoke_reason' => $reason, 'deduct_from' => null]);
        $r = $this->get($id);
        $this->db->where('id', $id)->update('bx_balance_requests', ['revoke_hash' => self::revokeSeal($r)]);
        $this->db->trans_complete();
        return ['status' => 'revoked', 'entitled_rows_removed' => $removed, 'leaves_cancelled' => count($plan['leaves'])];
    }

    /** Ask the Slack bot to look at the feed now (a bare signal, no data); the bot's own poll covers a miss. */
    public function poke(): void
    {
        $url = trim((string) $this->config->item('bx_notify_url'));
        if ($url === '') {
            return;
        }
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'timeout' => 1, 'ignore_errors' => true,
            'header' => "Content-Length: 0\r\n"]]);
        @file_get_contents($url, false, $ctx);
    }

    public function markNotified(int $id, string $which, string $dm = ''): void
    {
        if ($which === 'clear') { // the approver's DM lost its buttons
            $this->db->where('id', $id)->update('bx_balance_requests', ['approver_dm' => null]);
            return;
        }
        if ($which === 'deadline') {
            $this->db->where('id', $id)->update('bx_balance_requests', ['deadline_notified_on' => self::now('Y-m-d')]);
            return;
        }
        if ($which === 'request' && preg_match('/^[A-Z0-9]{1,20}:[0-9]{1,12}\.[0-9]{1,8}$/', $dm)) {
            $this->db->where('id', $id)->update('bx_balance_requests', ['approver_dm' => $dm]); // where that DM is
        }
        if ($which === 'remind') {
            $this->db->where('id', $id)->update('bx_balance_requests', ['sign_reminded_at' => self::now()]);
            return;
        }
        $column = ['decision' => 'decision_notified', 'sign' => 'sign_notified', 'revoke' => 'revoke_notified',
            'answer' => 'answer_notified', 'withdraw' => 'withdraw_notified'][$which] ?? 'notified';
        $this->db->where('id', $id)->update('bx_balance_requests', [$column => 1]);
    }
}
