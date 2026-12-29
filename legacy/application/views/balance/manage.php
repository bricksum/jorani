<?php
/**
 * bricksum: HR menu › 연차 이월·선사용 관리 (Balance::manage) — every request as a searchable, paged board, what
 * waits for the approver's signature, and the settlement consent form. Own requests stay on balance (leave menu).
 */
$state = ['unsigned' => '서명 대기', 'pending' => '승인 대기', 'approved' => '승인됨', 'rejected' => '반려됨', 'agreed' => '동의함', 'declined' => '동의 안 함', 'revoked' => '취소', 'withdrawn' => '철회'];
$kind = ['carryover' => '이월', 'advance' => '차년도 선사용', 'settlement' => '퇴직 정산 동의서'];
$qs = fn($n) => '?' . http_build_query(array_filter(['q' => $board['q'], 'status' => $board['status'], 'kind' => $board['kind']], 'strlen') + ['page' => $n]);
$filtered = $board['q'] !== '' || $board['status'] !== '' || $board['kind'] !== '';
?>
<div class="row-fluid"><div class="span12 bx-balance">
<h2>연차 이월·선사용 관리</h2>
<?php echo $flash_partial_view; ?>

<?php if ($awaiting) { ?>
<div class="bx-tosign">
  <h3>승인할 신청 <span class="bx-count"><?php echo count($awaiting); ?></span></h3>
  <ul>
  <?php foreach ($awaiting as $r) { ?>
    <li><a class="btn btn-primary btn-small" href="<?php echo base_url() . 'balance/view/' . (int) $r['id']; ?>">검토하고 승인</a>
      #<?php echo (int) $r['id']; ?> <?php echo html_escape(Balance::title($r)); ?> · <?php echo html_escape(bx_fullname($r['firstname'], $r['lastname'])); ?></li>
  <?php } ?>
  </ul>
</div>
<?php } ?>

<section class="bx-panel">
  <form class="bx-board-search" method="get" action="<?php echo base_url(); ?>balance/manage">
    <input type="search" name="q" value="<?php echo html_escape($board['q']); ?>" placeholder="제목 또는 신청자" aria-label="제목 또는 신청자로 검색">
    <select name="status" aria-label="상태" onchange="this.form.submit()"><option value="">상태 전체</option><?php foreach ($state as $k => $label) { ?><option value="<?php echo $k; ?>"<?php echo $board['status'] === $k ? ' selected' : ''; ?>><?php echo $label; ?></option><?php } ?></select>
    <select name="kind" aria-label="종류" onchange="this.form.submit()"><option value="">종류 전체</option><?php foreach ($kind as $k => $label) { ?><option value="<?php echo $k; ?>"<?php echo $board['kind'] === $k ? ' selected' : ''; ?>><?php echo $label; ?></option><?php } ?></select>
    <button type="submit" class="btn">검색</button>
    <?php if ($filtered) { ?><a href="<?php echo base_url(); ?>balance/manage">전체 보기</a><?php } ?>
    <span class="muted">총 <?php echo (int) $board['total']; ?>건</span>
  </form>
  <table class="table table-bordered table-condensed bx-balance-list bx-board">
    <thead><tr><th>번호</th><th>제목</th><th>신청자</th><th>상태</th><th>작성일</th></tr></thead>
    <tbody>
    <?php if (!$board['rows']) { ?><tr><td colspan="5" class="muted">신청이 없습니다.</td></tr><?php } ?>
    <?php foreach ($board['rows'] as $r) { ?>
      <tr<?php echo $r['status'] === 'pending' ? ' class="bx-board-pending"' : ''; ?>>
        <td><?php echo (int) $r['id']; ?></td>
        <td class="bx-board-title"><a href="<?php echo base_url() . 'balance/view/' . (int) $r['id']; ?>"><?php echo html_escape(Balance::title($r)); ?></a></td>
        <td><?php echo html_escape(bx_fullname($r['firstname'], $r['lastname'])); ?></td>
        <td><span class="bx-pill"><?php echo $state[$r['status']] ?? html_escape($r['status']); ?></span></td>
        <td><?php echo html_escape(substr($r['created_at'], 0, 10)); ?></td>
      </tr>
    <?php } ?>
    </tbody>
  </table>
  <?php if ($board['pages'] > 1) { ?>
  <div class="pagination pagination-centered"><ul>
    <li class="<?php echo $board['page'] === 1 ? 'disabled' : ''; ?>"><a href="<?php echo $qs(max(1, $board['page'] - 1)); ?>">‹ 이전</a></li>
    <?php for ($n = 1; $n <= $board['pages']; $n++) { ?><li class="<?php echo $n === $board['page'] ? 'active' : ''; ?>"><a href="<?php echo $qs($n); ?>"><?php echo $n; ?></a></li><?php } ?>
    <li class="<?php echo $board['page'] === $board['pages'] ? 'disabled' : ''; ?>"><a href="<?php echo $qs(min($board['pages'], $board['page'] + 1)); ?>">다음 ›</a></li>
  </ul></div>
  <?php } ?>
</section>

<?php if ($is_approver) { ?>
<details class="bx-settle-fold"><summary>퇴직 정산 동의서 작성 (선사용한 직원이 퇴직할 때만)</summary>
  <p class="muted">퇴직하는 직원의 선사용분이 발생 연차로 충당되지 않았을 때, 금액을 정해 동의를 요청합니다(핸드북 제8항). 직원은 서명해 동의하거나 거부할 수 있고, 거부하면 전액 지급 후 14일 이내 반환합니다. 퇴직금에서는 공제하지 않습니다.</p>
  <?php echo form_open('balance/settlement', ['class' => 'bx-form bxb-grid']); ?>
    <label>직원<select name="employee" required><?php foreach ($people as $p) { ?><option value="<?php echo (int) $p['id']; ?>"><?php echo html_escape(bx_fullname($p['firstname'], $p['lastname'])); ?></option><?php } ?></select></label>
    <label>퇴직일<input type="date" name="resign_date" required></label>
    <label>충당되지 않은 일수<input type="number" name="days" min="0.5" max="7" step="0.5" required></label>
    <label>1일 통상임금 (원)<input type="number" name="daily_wage" min="1" step="1" required></label>
    <label class="bxb-grid-wide">공제 대상 임금<input type="text" name="pay_target" maxlength="100" value="퇴직월 급여"></label>
    <div class="bxb-grid-wide"><button type="submit" class="btn">동의서 만들기</button></div>
  <?php echo form_close(); ?>
</details>
<?php } ?>
</div></div>
