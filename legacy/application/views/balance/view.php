<?php
/**
 * bricksum: one carry-over or next-year-leave-early request — the document as signed, both signatures, and
 * the sign / approve actions (controllers/Balance.php).
 */
$state = ['unsigned' => '서명 대기', 'pending' => '승인 대기', 'approved' => '승인됨', 'rejected' => '반려됨', 'agreed' => '동의함', 'declined' => '동의 안 함', 'revoked' => '승인 취소됨', 'withdrawn' => '철회', 'expired' => '만료', 'recalled' => '회수'];
$d = fn($x) => rtrim(rtrim(number_format((float) $x, 1, '.', ''), '0'), '.') . '일';
$isSettlement = $req['kind'] === 'settlement';
$sealMark = fn($ok) => $ok === null ? '' : ($ok ? '<span class="bx-seal-ok">✓ 봉인 일치</span>' : '<span class="bx-seal-bad">✗ 봉인 불일치 — 서명 후 내용이 바뀌었습니다</span>');
$sig = function (?string $img, ?string $at, ?string $ip, string $who, ?array $user) { ?>
  <div class="bx-sig">
    <p class="muted"><?php echo html_escape($who); ?><?php echo $user ? ' · ' . html_escape(bx_fullname($user['firstname'], $user['lastname'])) : ''; ?></p>
    <?php if ($img && str_starts_with($img, 'data:image/png;base64,')) { ?>
      <img src="<?php echo html_escape($img); ?>" alt="<?php echo html_escape($who); ?> 서명" class="bx-sig-img">
      <p class="muted"><?php echo html_escape($at . ' (KST)' . ($ip ? ' · ' . $ip : '')); ?></p>
    <?php } else { ?><p class="bx-sig-empty">서명 전</p><?php } ?>
  </div>
<?php }; ?>
<div class="row-fluid"><div class="span12 bx-balance bx-view">
<p class="bx-noprint"><?php if ((int) $req['employee'] !== (int) $this->session->userdata('id')) { ?><a href="<?php echo base_url(); ?>balance/manage">← 연차 이월·선사용 관리</a><?php } else { ?><a href="<?php echo base_url(); ?>balance">← 연차 이월·선사용</a><?php } ?> · <a href="#" onclick="window.print(); return false;">인쇄 / PDF로 저장</a></p>
<h2><?php echo html_escape(Balance::title($req)); ?> #<?php echo (int) $req['id']; ?> <span class="bx-pill"><?php echo $state[$req['status']] ?? html_escape($req['status']); ?></span></h2>
<?php echo $flash_partial_view; ?>

<div class="bx-doc"><?php echo nl2br(html_escape((string) $req['document'])); ?></div>
<?php if ($req['reason'] !== '' && strpos((string) $req['document'], '사유: ') === false) { ?><p><strong>사유</strong> <?php echo html_escape($req['reason']); ?></p><?php } ?>

<div class="bx-sigs">
  <?php $sig($req['employee_signature'], $req['employee_signed_at'], $req['employee_signed_ip'], $isSettlement ? '사원' : '신청 사원', $employee); ?>
  <?php if (!$isSettlement) { $sig($req['approver_signature'], $req['approver_signed_at'], $req['approver_signed_ip'], '승인 (회사)', $approver); } ?>
</div>
<?php if ($req['employee_hash'] || $req['approver_hash'] || $req['revoke_hash']) { ?>
<div class="bx-seals">
  <p><strong>위변조 방지 봉인 (SHA-256)</strong></p>
  <?php if ($req['employee_hash']) { ?><p>신청자 서명 봉인 <code><?php echo html_escape($req['employee_hash']); ?></code> <?php echo $sealMark($seal['employee']); ?></p><?php } ?>
  <?php if ($req['approver_hash']) { ?><p>승인 봉인 <code><?php echo html_escape($req['approver_hash']); ?></code> <?php echo $sealMark($seal['approver']); ?></p><?php } ?>
  <?php if ($req['revoke_hash']) { ?><p>취소 봉인 <code><?php echo html_escape($req['revoke_hash']); ?></code> <?php echo $sealMark($seal['revoke']); ?></p><?php } ?>
  <p class="muted">서명 시점의 문서·서명·시각·주소로 계산한 값입니다. 신청자는 Slack DM으로 받은 값과 이 값을 대조해 회사 보관본이 바뀌지 않았는지 확인할 수 있습니다.</p>
</div>
<?php } ?>
<?php if ($req['status'] === 'declined') { ?><p class="alert">동의하지 않음 · <?php echo html_escape($req['decided_at'] ?? ''); ?> — 임금은 전액 지급하고, 정산 금액은 퇴직일부터 14일 이내에 반환합니다.</p><?php } ?>
<?php if ($req['status'] === 'withdrawn') { ?><p class="alert">신청자가 철회함 · <?php echo html_escape($req['decided_at'] ?? ''); ?> (KST)</p><?php } ?>
<?php if ($req['status'] === 'expired') { ?><p class="alert">만료됨 · <?php echo html_escape($req['decided_at'] ?? ''); ?> (KST) — 14일 동안 서명되지 않아 자동으로 닫혔습니다. 필요하면 새로 신청해 주세요.</p><?php } ?>
<?php if ($req['status'] === 'recalled') { ?><p class="alert">승인자가 회수함 · <?php echo html_escape($req['decided_at'] ?? ''); ?> (KST)</p><?php } ?>
<?php if ($req['status'] === 'revoked') { ?><div class="alert">승인 취소됨 · <?php echo html_escape(($req['revoked_at'] ?? '') . ' (KST) · 사유: ' . ($req['revoke_reason'] ?? '')); ?> — 이 신청으로 더해지거나 빠진 부여 일수는 지워졌습니다.</div><?php } ?>
<?php if ($grants) { ?>
<div class="bx-panel bx-grants">
  <h3>이 신청으로 반영된 부여 일수</h3>
  <table class="table table-condensed"><thead><tr><th>연차 기간</th><th class="num">일수</th><th>내용</th></tr></thead><tbody>
  <?php foreach ($grants as $g) { ?><tr><td><?php echo html_escape($g['startdate'] . ' ~ ' . $g['enddate']); ?></td><td class="num"><?php echo ((float) $g['days'] > 0 ? '+' : '') . rtrim(rtrim(number_format((float) $g['days'], 1, '.', ''), '0'), '.'); ?>일</td><td><?php echo html_escape($g['description']); ?></td></tr><?php } ?>
  </tbody></table>
</div>
<?php } ?>
<?php if ($req['status'] === 'rejected') { ?><div class="alert alert-error">반려됨 · <?php echo html_escape(($req['decided_at'] ?? '') . ($approver ? ' · ' . bx_fullname($approver['firstname'], $approver['lastname']) : '')); ?><?php if (!empty($req['reject_reason'])) { ?><br><strong>사유</strong> <?php echo html_escape($req['reject_reason']); ?><?php } ?>
  <?php if ((int) $req['employee'] === (int) $this->session->userdata('id')) { ?><br><a class="bx-noprint" href="<?php echo base_url() . 'balance?tab=' . html_escape($req['kind']); ?>">다시 신청하기</a><?php } ?></div><?php } ?>
<?php if ($viewer_note !== '' && in_array($req['status'], ['pending', 'approved', 'unsigned'], true)) { ?><p class="muted bx-noprint">승인·반려·승인 취소는 승인자(<?php echo html_escape($viewer_note); ?>)만 할 수 있습니다. 이 화면은 열람용입니다.</p><?php } ?>

<?php if ($can_sign) { ?>
  <h3 class="bx-noprint">서명</h3>
  <?php if ($isSettlement) { ?>
  <p class="bx-noprint">위 금액의 공제에 동의하면 서명하세요. 동의하지 않아도 불이익은 없으며, 그 경우 임금은 전액 지급되고 정산 금액을 퇴직일부터 14일 이내에 반환합니다.</p>
  <?php echo form_open('balance/sign/' . (int) $req['id'], ['class' => 'bx-noprint']); ?>
    <?php $this->load->view('balance/_pad', ['pad_label' => '사원 서명 (공제 동의)']); ?>
    <button type="submit" class="btn btn-primary">서명하고 동의</button>
  <?php echo form_close(); ?>
  <?php echo form_open('balance/decline/' . (int) $req['id'], ['class' => 'bx-noprint', 'style' => 'margin-top:8px', 'onsubmit' => "return confirm('동의하지 않음으로 기록할까요? 정산 금액은 반환 절차로 정산합니다.')"]); ?>
    <button type="submit" class="btn">동의하지 않음 (반환으로 정산)</button>
  <?php echo form_close(); ?>
  <?php } else { ?>
  <p class="bx-noprint">위 내용을 확인하고 서명하면 신청이 승인자에게 갑니다.</p>
  <?php echo form_open('balance/sign/' . (int) $req['id'], ['class' => 'bx-noprint']); ?>
    <?php if ($req['kind'] === 'carryover') { ?><label class="checkbox bx-choice"><input type="checkbox" name="choice_ack" value="1" required> 남은 연차를 사용기한 뒤 <strong>수당으로 받을 수 있음</strong>을 알고, 수당 대신 이월하는 것을 본인이 선택합니다.</label><?php } ?>
    <?php $this->load->view('balance/_pad', ['pad_label' => '신청자 서명']); ?>
    <button type="submit" class="btn btn-primary">서명하고 신청</button>
  <?php echo form_close(); ?>
  <?php } ?>
<?php } ?>

<?php if ($can_recall) { ?>
  <?php echo form_open('balance/recall/' . (int) $req['id'], ['class' => 'bx-noprint', 'style' => 'margin:8px 0 16px', 'onsubmit' => "return confirm('보낸 문서를 회수할까요? 직원은 더 이상 서명할 수 없습니다.')"]); ?>
    <button type="submit" class="btn">문서 회수</button> <span class="muted">신청자 서명 대기 중입니다. 서명 전까지 회수할 수 있습니다.</span>
  <?php echo form_close(); ?>
<?php } ?>

<?php if ($can_withdraw) { ?>
  <?php echo form_open('balance/withdraw/' . (int) $req['id'], ['class' => 'bx-noprint', 'style' => 'margin:8px 0 16px', 'onsubmit' => "return confirm('이 신청을 철회할까요? 철회하면 승인 절차가 멈춥니다.')"]); ?>
    <button type="submit" class="btn">신청 철회</button> <span class="muted">승인 전까지 본인이 철회할 수 있습니다.</span>
  <?php echo form_close(); ?>
<?php } ?>

<?php if ($summary) { $p = $summary['periods']; $n = $d($req['days']); ?>
<div class="bx-panel bx-noprint bx-summary">
  <h3>승인 전 확인</h3>
  <dl class="bx-summary-list">
    <dt>신청자 현재 잔여 연차</dt><dd><?php echo $d($summary['credit']); ?></dd>
    <dt>승인된 선사용 누적</dt><dd><?php echo $d($summary['advance_approved']); ?> / 한도 <?php echo $d($summary['limit']); ?></dd>
    <dt>진행 중인 다른 신청</dt><dd><?php if (!$summary['others']) { ?>없음<?php } else { foreach ($summary['others'] as $o) { ?><a href="<?php echo base_url() . 'balance/view/' . (int) $o['id']; ?>">#<?php echo (int) $o['id']; ?> <?php echo html_escape(Balance::title($o)); ?></a> (<?php echo $state[$o['status']] ?? ''; ?>) <?php } } ?></dd>
    <?php if ($summary['carryable'] !== null) { ?><dt>지금 이월 가능한 일수</dt><dd><?php echo $d($summary['carryable']); ?> <span class="muted">(이 신청 제외, 선사용 일수와 진행 중인 다른 이월을 뺀 값)</span></dd><?php } ?>
    <?php if ($p) { ?><dt>승인 기한</dt><dd><?php echo html_escape($p[1]); ?> <span class="muted">(이 신청서가 서명된 연차 기간의 마지막 날. 지나면 승인할 수 없습니다)</span></dd><?php } ?>
    <dt>승인하면</dt><dd><?php if (!$p) { ?>연차 기간을 알 수 없습니다(휴가 규칙·입사일 확인).<?php } elseif ($req['kind'] === 'carryover') { ?>이번 기간(<?php echo html_escape($p[0] . ' ~ ' . $p[1]); ?>)에서 <strong>−<?php echo $n; ?></strong>, 다음 기간(<?php echo html_escape($p[2] . ' ~ ' . $p[3]); ?>)에 <strong>+<?php echo $n; ?></strong><?php } else { ?>이번 기간(<?php echo html_escape($p[0] . ' ~ ' . $p[1]); ?>)에 <strong>+<?php echo $n; ?></strong>, 다음 기간(<?php echo html_escape($p[2] . ' ~ ' . $p[3]); ?>)에서 <strong>−<?php echo $n; ?></strong><?php } ?></dd>
  </dl>
  <?php if ($req['kind'] === 'advance' && $summary['credit'] > 0) { ?><p class="bx-warn">신청자에게 연차가 <?php echo $d($summary['credit']); ?> 남아 있습니다. 선사용은 연차가 부족할 때 쓰는 제도입니다(제7항).</p><?php } ?>
  <?php if ($summary['ended']) { ?><p class="bx-warn">이 신청서가 서명된 연차 기간이 이미 끝나 승인할 수 없습니다. 반려하고 새로 신청받아 주세요.</p><?php } ?>
</div>
<?php } ?>

<?php if ($can_decide) { ?>
  <h3 class="bx-noprint"><?php echo $summary && $summary['ended'] ? '반려' : '승인'; ?></h3>
  <?php if (!($summary && $summary['ended'])) { // a form whose period ended can only be rejected ?>
  <?php echo form_open('balance/decide/' . (int) $req['id'], ['class' => 'bx-noprint']); ?>
    <input type="hidden" name="decision" value="approve">
    <?php $this->load->view('balance/_pad', ['pad_label' => '승인자 서명']); ?>
    <button type="submit" class="btn btn-primary">서명하고 승인</button>
  <?php echo form_close(); ?>
  <?php } ?>
  <?php echo form_open('balance/decide/' . (int) $req['id'], ['class' => 'bx-noprint bxb-grid', 'onsubmit' => "return confirm('반려할까요?')", 'style' => 'margin-top:16px']); ?>
    <input type="hidden" name="decision" value="reject">
    <label class="bxb-grid-wide"><span>반려 사유 <span class="muted">(신청자에게 그대로 전달됩니다)</span></span><input type="text" name="reason" maxlength="300" required></label>
    <div class="bxb-grid-wide"><button type="submit" class="btn">반려</button></div>
  <?php echo form_close(); ?>
<?php } ?>
<?php if ($can_revoke) { ?>
<div class="bx-panel bx-noprint bx-manage">
  <h3>승인 이후 관리</h3>
  <p class="muted">승인을 취소하면 이 신청으로 반영된 부여 일수가 지워지고, 신청자에게 Slack으로 알립니다. 수정하면 기존 건을 취소한 뒤 고친 일수로 새 신청서를 신청자에게 보내 다시 서명받습니다.</p>
  <?php if ($revoke_plan && $revoke_plan['blocked']) { ?>
    <p class="bx-warn">이 신청으로 생긴 연차 중 <?php echo $d($revoke_plan['short']); ?>을 이미 시작했거나 지난 휴가(또는 기간 경계에 걸친 휴가)에 썼습니다. 그런 휴가는 여기서 취소할 수 없어 <strong>승인 취소와 수정이 막혀 있습니다.</strong></p>
  <?php } else { ?>
    <?php if ($revoke_plan && $revoke_plan['leaves']) { ?>
    <div class="bx-warn">승인을 취소하거나 수정하면 잔여 연차가 모자라, 아직 시작하지 않은 아래 휴가가 <strong>함께 취소됩니다.</strong>
      <ul><?php foreach ($revoke_plan['leaves'] as $l) { ?><li><?php echo html_escape($l['startdate'] . ' ~ ' . $l['enddate']); ?> (<?php echo $d($l['duration']); ?>, <?php echo (int) $l['status'] === LMS_ACCEPTED ? '승인됨' : '승인 대기'; ?>)</li><?php } ?></ul></div>
    <?php } ?>
  <?php echo form_open('balance/revoke/' . (int) $req['id'], ['class' => 'bxb-grid', 'onsubmit' => "return confirm('승인을 취소할까요? 반영된 부여 일수가 지워집니다." . ($revoke_plan && $revoke_plan['leaves'] ? ' 위에 표시된 휴가 ' . count($revoke_plan['leaves']) . '건도 함께 취소됩니다.' : '') . "')"]); ?>
    <label class="bxb-grid-wide">취소 사유<input type="text" name="reason" maxlength="300" required></label>
    <div class="bxb-grid-wide"><button type="submit" class="btn">승인 취소</button></div>
  <?php echo form_close(); ?>
  <?php echo form_open('balance/correct/' . (int) $req['id'], ['class' => 'bxb-grid', 'style' => 'margin-top:16px', 'onsubmit' => "return confirm('기존 건을 취소하고 고친 신청서를 보낼까요?" . ($revoke_plan && $revoke_plan['leaves'] ? ' 위에 표시된 휴가 ' . count($revoke_plan['leaves']) . '건도 함께 취소됩니다.' : '') . "')"]); ?>
    <label>고친 일수<input type="number" name="days" min="0.5" max="25" step="0.5" value="<?php echo html_escape((float) $req['days']); ?>" required></label>
    <label class="bxb-grid-wide">수정 사유<input type="text" name="reason" maxlength="300" required></label>
    <div class="bxb-grid-wide"><button type="submit" class="btn">수정해서 다시 보내기</button></div>
  <?php echo form_close(); ?>
  <?php } ?>
</div>
<?php } ?>
</div></div>
