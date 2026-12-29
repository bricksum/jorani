<?php

if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * bricksum: the web page for carry-over (이월) and next-year-leave-early (차년도 선사용) requests, signed
 * electronically. Everyone makes and signs their own requests and sees their history; the approver
 * (BX_BALANCE_APPROVER_EMAIL), HR and administrators see everyone's. The detail page shows the document as
 * signed and both signatures; the approver signs there to approve. Rules: models/Bxbalance_model.php, shared
 * with the Slack bot's API (controllers/Bxapi.php).
 */
class Balance extends CI_Controller
{
    private const MESSAGES = [
        'exceeds_balance' => '이월할 수 있는 일수를 넘었습니다. 이미 신청한 이월과 당겨 쓴(선사용) 일수는 이월할 수 없습니다.',
        'no_advance' => '이 직원의 승인된 선사용 일수(이미 보낸 정산 동의서 제외)보다 많습니다. 정산할 선사용이 있는지 확인해 주세요.',
        'period_ended' => '이 신청서가 서명된 연차 기간이 이미 끝났습니다. 반려하고 새로 신청받아 주세요.',
        'used_already' => '이 신청으로 생긴 연차를 이미 시작했거나 지난 휴가, 또는 취소 요청 중인 휴가에 썼기 때문에 승인을 취소할 수 없습니다. 그런 휴가는 여기서 취소되지 않습니다.',
        'advance_limit' => '차년도 선사용은 누적 7일(진행 중인 신청 포함)까지입니다.',
        'no_contract' => '휴가 규칙(계약)이 지정되지 않았습니다. 관리자에게 문의하세요.',
        'invalid_input' => '입력값을 확인해 주세요. 일수는 0.5일 단위입니다.',
        'invalid_settlement' => '입력값을 확인해 주세요. 일수는 0.5일 단위, 금액은 0보다 커야 하고, 퇴직일은 실제 날짜여야 합니다.',
        'not_recallable' => '이미 답했거나, 승인자가 보낸 문서가 아니어서 회수할 수 없습니다.',
        'invalid_signature' => '서명을 그려 주세요.',
        'signature_required' => '승인하려면 서명이 필요합니다.',
        'not_approver' => '이 신청의 승인자가 아닙니다.',
        'not_pending' => '이미 처리됐거나 아직 신청자 서명 전입니다.',
        'not_owner' => '본인 문서만 처리할 수 있습니다.',
        'not_unsigned' => '이미 서명했거나 답한 문서입니다.',
        'unknown_request' => '신청을 찾을 수 없습니다.',
        'unknown_employee' => '직원을 찾을 수 없습니다.',
        'not_approved' => '승인된 이월·선사용만 취소할 수 있습니다.',
        'reason_required' => '사유를 적어 주세요.',
        'choice_required' => '이월은 수당 대신 본인 선택으로 넘긴다는 확인에 체크해야 합니다.',
    ];

    public function __construct()
    {
        parent::__construct();
        setUserContext($this);
        $this->load->model('bxbalance_model');
        $this->lang->load('global', $this->language);
        $this->load->helper('form');
    }

    private function me(): int
    {
        return (int) $this->session->userdata('id');
    }

    private function seesAll(): bool
    {
        return $this->bxbalance_model->approverId() === $this->me() || $this->is_hr || $this->is_admin;
    }

    private function render(string $view, array $data): void
    {
        $data = array_merge(getUserContext($this), $data);
        $data['flash_partial_view'] = $this->load->view('templates/flash', $data, TRUE);
        $this->load->view('templates/header', $data);
        $this->load->view('menu/index', $data);
        $this->load->view($view, $data);
        $this->load->view('templates/footer');
    }

    private function flash(array $r, string $ok): void
    {
        if (!isset($r['error'])) {
            $this->bxbalance_model->poke(); // tell the Slack bot now instead of at its next poll
        }
        $this->session->set_flashdata('msg', isset($r['error']) ? (self::MESSAGES[$r['error']] ?? '처리하지 못했습니다.') : $ok);
        $this->session->set_flashdata('msg_type', isset($r['error']) ? 'error' : 'success'); // templates/flash.php colours it
    }

    public function index(): void
    {
        $this->auth->checkIfOperationIsAllowed('list_leaves');
        $me = $this->me();
        $this->bxbalance_model->expireDrafts();
        [, $typeName] = $this->bxbalance_model->annualType($me);
        $this->load->model('leaves_model');
        $approverId = $this->bxbalance_model->approverId();
        $this->render('balance/index', [
            'title' => '연차 이월·선사용',
            'credit' => (float) $this->leaves_model->getLeavesTypeBalanceForEmployee($me, $typeName),
            'outstanding' => $this->bxbalance_model->outstandingAdvance($me),
            'advance_approved' => $this->bxbalance_model->approvedAdvance($me),
            'carryable' => ($p = $this->bxbalance_model->periods($me)) ? $this->bxbalance_model->carryable($me, $p) : 0.0,
            'limit' => Bxbalance_model::ADVANCE_LIMIT,
            'mine' => $this->bxbalance_model->listing(['employee' => $me]),
            'is_approver' => $approverId !== null && $approverId === $me,
            'sees_all' => $this->seesAll(),
            'to_sign' => $this->bxbalance_model->listing(['employee' => $me, 'status' => 'unsigned']),
            'approver_set' => $approverId !== null,
            'periods' => $this->bxbalance_model->periods($me),
            'advanced_now' => (function () use ($me) {
                $p = $this->bxbalance_model->periods($me);
                if (!$p) { return 0.0; }
                $row = $this->db->select_sum('days')->where('employee', $me)->where('startdate', $p[0])
                    ->like('description', '[차년도 선사용] ', 'after')->get('entitleddays')->row_array();
                return (float) ($row['days'] ?? 0);
            })(),
            'tab' => in_array($this->input->get('tab'), ['mine', 'advance', 'carryover'], true) ? $this->input->get('tab') : null,
            'approver_name' => $approverId ? (function ($u) { return $u ? bx_fullname($u['firstname'], $u['lastname']) : ''; })(
                $this->db->select('firstname, lastname')->where('id', $approverId)->get('users')->row_array()) : '',
        ]);
    }

    /** HR menu › 연차 이월·선사용 관리: the approver, HR and administrators handle requests here (own ones stay on index). */
    public function manage(): void
    {
        $this->auth->checkIfOperationIsAllowed('list_leaves');
        if (!$this->seesAll()) {
            redirect('notfound');
        }
        $me = $this->me();
        $approverId = $this->bxbalance_model->approverId();
        $isApprover = $approverId === $me;
        $this->bxbalance_model->expireDrafts();
        $this->load->model('users_model');
        $this->render('balance/manage', [
            'approver_name' => $approverId && !$isApprover
                ? (function ($u) { return bx_fullname($u['firstname'], $u['lastname']); })($this->users_model->getUsers($approverId)) : '',
            'title' => '연차 이월·선사용 관리',
            'board' => $this->board(),
            'answered' => $isApprover ? array_values(array_filter($this->bxbalance_model->listing(['kind' => 'settlement']),
                fn($r) => in_array($r['status'], ['agreed', 'declined'], true)
                    && (string) $r['decided_at'] >= date('Y-m-d H:i:s', strtotime(Bxbalance_model::now()) - 30 * 86400))) : [],
            'awaiting' => $isApprover ? $this->bxbalance_model->pendingWithDeadline() : [],
            'is_approver' => $isApprover,
            'people' => $isApprover
                ? $this->db->select('id, firstname, lastname')->where('active', 1)->where('id !=', $me)->order_by('id')->get('users')->result_array() : [],
        ]);
    }

    /** Every request as a board for the approver and HR: ?q= matches the title or the applicant, ?status= and ?kind= filter, ?page= pages by 15. */
    private function board(): array
    {
        $per = 15;
        $q = trim((string) $this->input->get('q'));
        // shortcut: filters and pages in PHP over listing(); fine for a few hundred rows, move to SQL LIMIT/LIKE beyond that
        $status = (string) $this->input->get('status');
        $kind = (string) $this->input->get('kind');
        $rows = array_values(array_filter($this->bxbalance_model->listing(), function ($r) use ($q, $status, $kind) {
            if (($status !== '' && $r['status'] !== $status) || ($kind !== '' && $r['kind'] !== $kind)) {
                return false;
            }
            return $q === '' || mb_stripos(self::title($r) . ' ' . bx_fullname($r['firstname'], $r['lastname']), $q) !== false
                || mb_stripos($r['firstname'] . $r['lastname'], str_replace(' ', '', $q)) !== false;
        }));
        $pages = max(1, (int) ceil(count($rows) / $per));
        $page = min($pages, max(1, (int) $this->input->get('page')));
        return ['rows' => array_slice($rows, ($page - 1) * $per, $per), 'q' => $q, 'status' => $status, 'kind' => $kind,
            'page' => $page, 'pages' => $pages, 'total' => count($rows)];
    }

    /** A request's board title, e.g. "차년도 선사용 신청 1일". */
    public static function title(array $r): string
    {
        $k = ['carryover' => '이월 신청서', 'advance' => '차년도 선사용 신청서', 'settlement' => '퇴직 정산 동의서'][$r['kind']] ?? $r['kind'];
        return $k . ' ' . rtrim(rtrim(number_format((float) $r['days'], 1, '.', ''), '0'), '.') . '일';
    }

    public function create(): void
    {
        $this->auth->checkIfOperationIsAllowed('list_leaves');
        $kind = $this->input->post('kind') === 'carryover' ? 'carryover' : 'advance';
        $back = 'balance?tab=' . $kind; // an error returns to the form it came from
        if ($kind === 'carryover' && $this->input->post('choice_ack') !== '1') {
            $this->flash(['error' => 'choice_required'], '');
            redirect($back);
        }
        if (trim((string) $this->input->post('signature')) === '') { // nothing is stored without a signature
            $this->flash(['error' => 'invalid_signature'], '');
            redirect($back);
        }
        $r = $this->bxbalance_model->create($this->me(), $kind, (float) $this->input->post('days'),
            $this->input->post('startdate') ?: null, $this->input->post('enddate') ?: null,
            $kind === 'carryover' ? '' : (string) $this->input->post('reason'),
            (string) $this->input->post('signature'), (string) $this->input->ip_address());
        if (empty($r['error']) && ($r['status'] ?? '') !== 'pending') {
            $r = ['error' => 'invalid_signature']; // the form always signs; an unsigned row here means no drawing came
        }
        $this->flash($r, '서명하고 신청했습니다. 승인자에게 Slack으로 알림이 갑니다.');
        redirect(isset($r['id']) ? 'balance/view/' . (int) $r['id'] : $back);
    }

    public function view(int $id): void
    {
        $this->auth->checkIfOperationIsAllowed('list_leaves');
        $req = $this->bxbalance_model->get($id);
        if (!$req || ((int) $req['employee'] !== $this->me() && !$this->seesAll())) {
            redirect('notfound');
        }
        $this->load->model('users_model');
        $approverId = $this->bxbalance_model->approverId();
        $this->render('balance/view', [
            'title' => '연차 이월·선사용 신청 #' . $id,
            'req' => $req,
            'employee' => $this->users_model->getUsers((int) $req['employee']),
            'approver' => $req['decided_by'] && in_array($req['status'], ['approved', 'rejected', 'revoked'], true)
                ? $this->users_model->getUsers((int) $req['decided_by']) : null,
            'can_sign' => $req['status'] === 'unsigned' && (int) $req['employee'] === $this->me(),
            'can_decide' => $req['status'] === 'pending' && $approverId === $this->me(), // own requests too (제12항)
            'can_withdraw' => in_array($req['status'], ['unsigned', 'pending'], true) && $req['kind'] !== 'settlement'
                && (int) $req['employee'] === $this->me(),
            'can_revoke' => $req['status'] === 'approved' && $req['kind'] !== 'settlement' && $approverId === $this->me(),
            'grants' => $this->db->select('startdate, enddate, days, description')->where('employee', (int) $req['employee'])
                ->like('description', '#' . $id . ' ', 'both')->order_by('startdate')->get('entitleddays')->result_array(),
            'seal' => $this->bxbalance_model->verify($req),
            'can_recall' => $req['status'] === 'unsigned' && !empty($req['drafted_by']) && $approverId === $this->me(),
            'summary' => $req['status'] === 'pending' && $this->seesAll() ? $this->summary($req) : null,
            'revoke_plan' => $req['status'] === 'approved' && $req['kind'] !== 'settlement' && $approverId === $this->me()
                ? $this->bxbalance_model->revokePlan($req) : null,
            // HR and administrators see every form but only the approver acts on it
            'viewer_note' => (int) $req['employee'] !== $this->me() && $approverId !== $this->me() && $approverId
                ? (function ($u) { return bx_fullname($u['firstname'], $u['lastname']); })($this->users_model->getUsers($approverId)) : '',
        ]);
    }

    /** What the approver needs to decide a pending request: the applicant's numbers and what approval would write. */
    private function summary(array $req): array
    {
        $employee = (int) $req['employee'];
        [, $typeName] = $this->bxbalance_model->annualType($employee);
        $this->load->model('leaves_model');
        $periods = $this->bxbalance_model->periods($employee, substr((string) $req['created_at'], 0, 10));
        $others = array_values(array_filter($this->bxbalance_model->listing(['employee' => $employee]),
            fn($r) => (int) $r['id'] !== (int) $req['id'] && in_array($r['status'], ['unsigned', 'pending'], true)));
        return [
            'credit' => (float) $this->leaves_model->getLeavesTypeBalanceForEmployee($employee, $typeName),
            'advance_approved' => $this->bxbalance_model->approvedAdvance($employee),
            'limit' => Bxbalance_model::ADVANCE_LIMIT,
            'others' => $others,
            'periods' => $periods,
            'ended' => $periods !== null && Bxbalance_model::now('Y-m-d') > $periods[1],
            'carryable' => $req['kind'] === 'carryover' && $periods ? $this->bxbalance_model->carryable($employee, $periods, (int) $req['id']) : null,
        ];
    }

    /** GET balance/preview?kind=&days= — the document text the form would create for the signed-in person. */
    public function preview(): void
    {
        $this->auth->checkIfOperationIsAllowed('list_leaves');
        $kind = $this->input->get('kind') === 'carryover' ? 'carryover' : 'advance';
        $days = max(0.5, min(25.0, round(((float) $this->input->get('days')) * 2) / 2));
        $me = $this->me();
        $user = $this->db->where('id', $me)->get('users')->row_array();
        $outstanding = $kind === 'advance' ? $this->bxbalance_model->approvedAdvance($me) : 0.0;
        $text = $this->bxbalance_model->document($kind, $user, $days, null, null, $this->bxbalance_model->periods($me), $outstanding,
            [], $kind === 'carryover' ? '' : (string) $this->input->get('reason'));
        $this->output->set_content_type('text/plain', 'utf-8')->set_output($text);
    }

    /** The approver revokes an approved request: its entitled days are removed (Bxbalance_model::revoke). */
    public function revoke(int $id): void
    {
        $this->auth->checkIfOperationIsAllowed('list_leaves');
        $r = $this->bxbalance_model->revoke($id, $this->me(), (string) $this->input->post('reason'));
        $this->flash($r, '승인을 취소했습니다. 이 신청으로 더해지거나 빠진 부여 일수를 지웠고'
            . (!empty($r['leaves_cancelled']) ? ', 그 연차로 잡혀 있던 휴가 ' . (int) $r['leaves_cancelled'] . '건도 함께 취소했습니다. ' : ', ')
            . '신청자에게 Slack으로 알립니다.');
        redirect('balance/view/' . $id);
    }

    /**
     * Correct an approved request: revoke it, then send the employee a new form with the corrected days to sign
     * (the signed text changes, so the employee signs again).
     */
    public function correct(int $id): void
    {
        $this->auth->checkIfOperationIsAllowed('list_leaves');
        $old = $this->bxbalance_model->get($id);
        if (trim((string) $this->input->post('reason')) === '') {
            $this->flash(['error' => 'reason_required'], '');
            redirect('balance/view/' . $id);
        }
        // One transaction: if the corrected form is refused (over the balance or the cap, bad days), the approved
        // request and its entitled days stay exactly as they were.
        $this->db->trans_begin();
        $r = $this->bxbalance_model->revoke($id, $this->me(), '수정: ' . (string) $this->input->post('reason'));
        if (isset($r['error'])) {
            $this->db->trans_rollback();
            $this->flash($r, '');
            redirect('balance/view/' . $id);
        }
        $new = $this->bxbalance_model->create((int) $old['employee'], $old['kind'], (float) $this->input->post('days'), null, null,
            '#' . $id . ' 수정: ' . (string) $this->input->post('reason'), null, '', $this->me());
        if (!isset($new['id'])) {
            $this->db->trans_rollback();
            $this->flash($new, '');
            redirect('balance/view/' . $id);
        }
        $this->db->where('id', $new['id'])->update('bx_balance_requests', ['replaces' => $id]);
        $this->db->trans_commit();
        $this->flash($new, '기존 신청을 취소하고, 고친 신청서를 신청자에게 보냈습니다. 신청자가 서명하면 승인 단계로 넘어갑니다.'
            . (!empty($r['leaves_cancelled']) ? ' 기존 연차로 잡혀 있던 휴가 ' . (int) $r['leaves_cancelled'] . '건도 함께 취소했습니다.' : ''));
        redirect(isset($new['id']) ? 'balance/view/' . (int) $new['id'] : 'balance/view/' . $id);
    }

    /** The approver drafts a settlement consent for a leaving employee (amount fixed now). */
    public function settlement(): void
    {
        $this->auth->checkIfOperationIsAllowed('list_leaves');
        $r = $this->bxbalance_model->createSettlement($this->me(), (int) $this->input->post('employee'), (float) $this->input->post('days'),
            (int) $this->input->post('amount'), (string) $this->input->post('resign_date'), (string) $this->input->post('pay_target'));
        $this->flash($r, '정산 동의서를 만들었습니다. 직원에게 Slack으로 서명 요청이 갑니다.');
        redirect(isset($r['id']) ? 'balance/view/' . (int) $r['id'] : ($this->seesAll() ? 'balance/manage' : 'balance')); // the error stays visible
    }

    public function decline(int $id): void
    {
        $this->auth->checkIfOperationIsAllowed('list_leaves');
        $r = $this->bxbalance_model->declineSettlement($id, $this->me());
        $this->flash($r, '동의하지 않음으로 기록했습니다. 임금은 전액 지급되고, 정산 금액은 퇴직일부터 14일 이내에 반환합니다.');
        redirect('balance/view/' . $id);
    }

    /** The employee withdraws their own request before it is decided. */
    public function withdraw(int $id): void
    {
        $this->auth->checkIfOperationIsAllowed('list_leaves');
        $r = $this->bxbalance_model->withdraw($id, $this->me());
        $this->flash($r, '신청을 철회했습니다.');
        redirect('balance/view/' . $id);
    }

    public function sign(int $id): void
    {
        $this->auth->checkIfOperationIsAllowed('list_leaves');
        $req = $this->bxbalance_model->get($id);
        if ($req && $req['kind'] === 'carryover' && $this->input->post('choice_ack') !== '1') {
            $this->flash(['error' => 'choice_required'], ''); // the same confirmation the web form asks for
            redirect('balance/view/' . $id);
        }
        $r = $this->bxbalance_model->sign($id, $this->me(), (string) $this->input->post('signature'), (string) $this->input->ip_address());
        $this->flash($r, ($r['status'] ?? '') === 'agreed' ? '서명하고 동의했습니다.' : '서명했습니다. 승인자에게 Slack으로 알림이 갑니다.');
        redirect('balance/view/' . $id);
    }

    public function decide(int $id): void
    {
        $this->auth->checkIfOperationIsAllowed('list_leaves');
        $r = $this->bxbalance_model->decide($id, $this->me(), (string) $this->input->post('decision'),
            (string) $this->input->post('signature'), (string) $this->input->ip_address(), (string) $this->input->post('reason'));
        $this->flash($r, ($r['status'] ?? '') === 'approved' ? '서명하고 승인했습니다. 부여 일수에 반영됐습니다.' : '반려했습니다. 신청자에게 사유와 함께 알립니다.');
        redirect('balance/view/' . $id);
    }

    /** The approver takes back a form they sent (settlement consent, corrected form) before the employee answers. */
    public function recall(int $id): void
    {
        $this->auth->checkIfOperationIsAllowed('list_leaves');
        $r = $this->bxbalance_model->recall($id, $this->me());
        $this->flash($r, '보낸 문서를 회수했습니다.');
        redirect('balance/view/' . $id);
    }
}
