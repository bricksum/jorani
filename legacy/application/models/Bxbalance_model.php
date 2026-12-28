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
    public const KINDS = ['carryover', 'advance'];
    public const ADVANCE_LIMIT = 7.0;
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

    /** The agreement (이월) or application (차년도 연차 사용) text, as on the handbook's forms. */
    public function document(string $kind, array $user, float $days, ?string $startdate, ?string $enddate, ?array $periods, float $outstandingBefore): string
    {
        $name = bx_fullname($user['firstname'] ?? '', $user['lastname'] ?? '');
        $d = fn($x) => rtrim(rtrim(number_format($x, 1, '.', ''), '0'), '.') . '일';
        $today = self::now('Y-m-d');
        if ($kind === 'carryover') {
            $until = $periods ? $periods[3] : '';
            return implode("\n", [
                '연차휴가 이월 합의서 (직원 핸드북 「근무·휴가」 제6항)',
                '',
                "사원 성명: $name",
                '이월 일수: ' . $d($days),
                "이월한 휴가의 사용기한: $until 까지",
                "합의일: $today",
                '',
                '사원은 휴가의 사용기간이 만료되기 전에 회사와 합의하여, 위 일수의 미사용 휴가에 대한 수당을 지급받는 대신 그 휴가를 위 사용기한까지 이월하여 사용한다. '
                . '이월한 휴가는 새로 발생한 휴가보다 먼저 사용한 것으로 처리하며, 사용기한까지 또는 퇴직으로 사용하지 못한 일수는 회사가 수당으로 지급한다. '
                . '이월하지 않은 나머지 미사용 휴가는 수당으로 지급한다.',
            ]);
        }
        $when = $startdate ? $startdate . ($enddate && $enddate !== $startdate ? " ~ $enddate" : '') : '(미정)';
        return implode("\n", [
            '차년도 연차 사용 신청서 (직원 핸드북 「근무·휴가」 제7항·제8항)',
            '',
            "사원 성명: $name",
            "사용할 날짜: $when",
            '이번 신청 일수: ' . $d($days),
            '누적 차년도 연차 사용 일수: ' . $d($outstandingBefore + $days) . ' (이번 신청 포함, 7일 한도)',
            "신청일: $today",
            '',
            '사원은 현재 사용할 수 있는 연차가 부족하여, 위 일수만큼 차년도에 발생할 연차 유급휴가를 그 발생 전에 사용하기를 신청한다. '
            . '사용한 일수는 차년도 연차가 발생하면 그만큼 차감한다.',
            '차년도 연차가 발생하기 전에 퇴직하거나, 실제 발생한 휴가가 사용한 일수보다 적은 상태로 퇴직하는 경우, 충당되지 않는 일수에 대하여 '
            . '그 휴가일에 받은 임금 상당액을 회사와 정산한다. 임금 공제는 퇴직 시 사원의 자유로운 의사에 따른 개별 동의가 있는 경우에 한하며, '
            . '퇴직금에서는 공제하지 않는다. 그 외에는 별도의 반환 절차로 정산하며 반환 기한은 퇴직일부터 14일 이내로 한다.',
        ]);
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

    /** [current period start, end, next period start, end] for this person today, or null without a contract. */
    public function periods(int $employeeId, ?string $refDate = null): ?array
    {
        $this->load->model('contracts_model');
        $start = '';
        $end = '';
        if ($this->contracts_model->getBoundaries($employeeId, $start, $end, $refDate ?? self::now('Y-m-d')) !== true) {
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
        $row = $this->db->select_sum('days')->where('employee', $employeeId)->where('kind', 'advance')
            ->where('status', 'approved')->where('deduct_from >', self::now('Y-m-d'))->get('bx_balance_requests')->row_array();
        $pending = $this->db->select_sum('days')->where('employee', $employeeId)->where('kind', 'advance')
            ->where_in('status', ['unsigned', 'pending'])->get('bx_balance_requests')->row_array();
        return (float) ($row['days'] ?? 0) + (float) ($pending['days'] ?? 0);
    }

    /**
     * Validate and store a request. Returns ['id' => int] or ['error' => code, 'message' => text, ...].
     */
    public function create(int $employeeId, string $kind, float $days, ?string $startdate, ?string $enddate, string $reason,
                           ?string $signature = null, string $ip = ''): array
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
        $outstandingBefore = $kind === 'advance' ? $this->outstandingAdvance($employeeId) : 0.0;
        $row = [
            'employee' => $employeeId, 'kind' => $kind, 'days' => $days, 'startdate' => $startdate, 'enddate' => $enddate,
            'reason' => mb_substr(trim(strip_tags($reason)), 0, 500), 'status' => $signed ? 'pending' : 'unsigned',
            'created_at' => self::now(),
            'document' => $this->document($kind, $user, $days, $startdate, $enddate, $periods, $outstandingBefore),
        ];
        if ($signed) {
            $row += ['employee_signature' => $signed, 'employee_signed_at' => self::now(), 'employee_signed_ip' => substr($ip, 0, 45)];
        }
        $this->db->insert('bx_balance_requests', $row);
        return ['id' => (int) $this->db->insert_id(), 'credit' => $credit, 'status' => $row['status']];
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
        $this->db->where('id', $id)->update('bx_balance_requests', ['status' => 'pending', 'employee_signature' => $signed,
            'employee_signed_at' => self::now(), 'employee_signed_ip' => substr($ip, 0, 45)]);
        return ['status' => 'pending'];
    }

    public function get(int $id): ?array
    {
        return $this->db->where('id', $id)->get('bx_balance_requests')->row_array() ?: null;
    }

    /** Rows with the employee's name, newest first; without the signature images (the detail page loads those). */
    public function listing(array $where = [], int $limit = 200): array
    {
        $this->db->select('r.id, r.employee, r.kind, r.days, r.startdate, r.enddate, r.reason, r.status, r.created_at, r.decided_at, r.decided_by,'
            . ' r.deduct_from, r.notified, r.decision_notified, r.employee_signed_at, r.approver_signed_at, u.firstname, u.lastname, u.email')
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
    public function decide(int $id, int $approverId, string $decision, ?string $signature = null, string $ip = ''): array
    {
        $req = $this->get($id);
        if (!$req) {
            return ['error' => 'unknown_request', 'message' => 'No request with this id.'];
        }
        if ($approverId <= 0 || $approverId !== $this->approverId()) {
            return ['error' => 'not_approver', 'message' => 'Only the configured approver decides these requests.'];
        }
        if ((int) $req['employee'] === $approverId) {
            return ['error' => 'not_approver', 'message' => 'Nobody decides their own request.'];
        }
        if ($req['status'] !== 'pending') {
            return ['error' => 'not_pending', 'message' => $req['status'] === 'unsigned' ? 'The employee has not signed yet.' : 'Already decided.', 'status' => $req['status']];
        }
        if (!in_array($decision, ['approve', 'reject'], true)) {
            return ['error' => 'invalid_input', 'message' => 'decision is approve or reject.'];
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
        if ($approverSignature) {
            $update += ['approver_signature' => $approverSignature, 'approver_signed_at' => self::now(), 'approver_signed_ip' => substr($ip, 0, 45)];
        }
        $this->db->trans_start();
        if ($decision === 'approve') {
            $periods = $this->periods($employeeId);
            if ($periods === null) {
                $this->db->trans_complete();
                return ['error' => 'no_contract', 'message' => 'The person has no contract.'];
            }
            [$curStart, $curEnd, $nextStart, $nextEnd] = $periods;
            [$typeId] = $this->annualType($employeeId);
            $days = (float) $req['days'];
            $note = sprintf('#%d %s', $id, self::now('Y-m-d'));
            $row = fn(string $s, string $e, float $d, string $label) => $this->db->insert('entitleddays', [
                'employee' => $employeeId, 'contract' => null, 'overtime' => 0, 'startdate' => $s, 'enddate' => $e,
                'type' => $typeId, 'days' => $d, 'description' => "$label $note",
            ]);
            if ($req['kind'] === 'carryover') {
                $row($nextStart, $nextEnd, $days, '[이월]');
            } else {
                $row($curStart, $curEnd, $days, '[차년도 선사용]');
                $row($nextStart, $nextEnd, -$days, '[차년도 선사용 차감]');
                $update['deduct_from'] = $nextStart;
            }
        }
        $this->db->where('id', $id)->update('bx_balance_requests', $update);
        $this->db->trans_complete();
        return ['status' => $update['status']];
    }

    public function markNotified(int $id, string $which): void
    {
        $column = $which === 'decision' ? 'decision_notified' : 'notified';
        $this->db->where('id', $id)->update('bx_balance_requests', [$column => 1]);
    }
}
