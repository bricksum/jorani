<?php
/**
 * bricksum: one carry-over or next-year-leave-early request — the document as signed, both signatures, and
 * the sign / approve actions (controllers/Balance.php).
 */
$state = ['unsigned' => '서명 대기', 'pending' => '승인 대기', 'approved' => '승인됨', 'rejected' => '반려됨', 'agreed' => '동의함', 'declined' => '동의 안 함'];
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
<div class="row-fluid"><div class="span12">
<p class="bx-noprint"><a href="<?php echo base_url(); ?>balance">← 연차 이월·선사용</a> · <a href="#" onclick="window.print(); return false;">인쇄 / PDF로 저장</a></p>
<h2>신청 #<?php echo (int) $req['id']; ?> <span class="bx-pill"><?php echo $state[$req['status']] ?? html_escape($req['status']); ?></span></h2>
<?php echo $flash_partial_view; ?>

<div class="bx-doc"><?php echo nl2br(html_escape((string) $req['document'])); ?></div>
<?php if ($req['reason'] !== '' && strpos((string) $req['document'], '사유: ') === false) { ?><p><strong>사유</strong> <?php echo html_escape($req['reason']); ?></p><?php } ?>

<div class="bx-sigs">
  <?php $sig($req['employee_signature'], $req['employee_signed_at'], $req['employee_signed_ip'], '신청 사원', $employee); ?>
  <?php if (!$isSettlement) { $sig($req['approver_signature'], $req['approver_signed_at'], $req['approver_signed_ip'], '승인 (회사)', $approver); } ?>
</div>
<?php if ($req['employee_hash'] || $req['approver_hash']) { ?>
<div class="bx-seals">
  <p><strong>위변조 방지 봉인 (SHA-256)</strong></p>
  <?php if ($req['employee_hash']) { ?><p>신청자 서명 봉인 <code><?php echo html_escape($req['employee_hash']); ?></code> <?php echo $sealMark($seal['employee']); ?></p><?php } ?>
  <?php if ($req['approver_hash']) { ?><p>승인 봉인 <code><?php echo html_escape($req['approver_hash']); ?></code> <?php echo $sealMark($seal['approver']); ?></p><?php } ?>
  <p class="muted">서명 시점의 문서·서명·시각·주소로 계산한 값입니다. 신청자는 Slack DM으로 받은 값과 이 값을 대조해 회사 보관본이 바뀌지 않았는지 확인할 수 있습니다.</p>
</div>
<?php } ?>
<?php if ($req['status'] === 'declined') { ?><p>동의하지 않음 · <?php echo html_escape($req['decided_at'] ?? ''); ?> — 임금은 전액 지급하고, 정산 금액은 퇴직일부터 14일 이내에 반환합니다.</p><?php } ?>
<?php if ($req['status'] === 'rejected') { ?><p>반려됨 · <?php echo html_escape(($req['decided_at'] ?? '') . ($approver ? ' · ' . bx_fullname($approver['firstname'], $approver['lastname']) : '')); ?></p><?php } ?>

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
    <?php $this->load->view('balance/_pad', ['pad_label' => '신청자 서명']); ?>
    <button type="submit" class="btn btn-primary">서명하고 신청</button>
  <?php echo form_close(); ?>
  <?php } ?>
<?php } ?>

<?php if ($can_decide) { ?>
  <h3 class="bx-noprint">승인</h3>
  <?php echo form_open('balance/decide/' . (int) $req['id'], ['class' => 'bx-noprint']); ?>
    <input type="hidden" name="decision" value="approve">
    <?php $this->load->view('balance/_pad', ['pad_label' => '승인자 서명']); ?>
    <button type="submit" class="btn btn-primary">서명하고 승인</button>
  <?php echo form_close(); ?>
  <?php echo form_open('balance/decide/' . (int) $req['id'], ['class' => 'bx-noprint', 'onsubmit' => "return confirm('반려할까요?')", 'style' => 'margin-top:8px']); ?>
    <input type="hidden" name="decision" value="reject">
    <button type="submit" class="btn">반려</button>
  <?php echo form_close(); ?>
<?php } ?>
</div></div>
