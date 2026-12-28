<?php
/**
 * bricksum: one carry-over or next-year-leave-early request — the document as signed, both signatures, and
 * the sign / approve actions (controllers/Balance.php).
 */
$state = ['unsigned' => '서명 대기', 'pending' => '승인 대기', 'approved' => '승인됨', 'rejected' => '반려됨'];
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
<p><a href="<?php echo base_url(); ?>balance">← 연차 이월·선사용</a></p>
<h2>신청 #<?php echo (int) $req['id']; ?> <span class="bx-pill"><?php echo $state[$req['status']] ?? html_escape($req['status']); ?></span></h2>
<?php echo $flash_partial_view; ?>

<div class="bx-doc"><?php echo nl2br(html_escape((string) $req['document'])); ?></div>
<?php if ($req['reason'] !== '') { ?><p><strong>사유</strong> <?php echo html_escape($req['reason']); ?></p><?php } ?>

<div class="bx-sigs">
  <?php $sig($req['employee_signature'], $req['employee_signed_at'], $req['employee_signed_ip'], '신청 사원', $employee); ?>
  <?php $sig($req['approver_signature'], $req['approver_signed_at'], $req['approver_signed_ip'], '승인 (회사)', $approver); ?>
</div>
<?php if ($req['status'] === 'rejected') { ?><p>반려됨 · <?php echo html_escape(($req['decided_at'] ?? '') . ($approver ? ' · ' . bx_fullname($approver['firstname'], $approver['lastname']) : '')); ?></p><?php } ?>

<?php if ($can_sign) { ?>
  <h3>서명</h3>
  <p>위 내용을 확인하고 서명하면 신청이 승인자에게 갑니다.</p>
  <?php echo form_open('balance/sign/' . (int) $req['id']); ?>
    <?php $this->load->view('balance/_pad', ['pad_label' => '신청자 서명']); ?>
    <button type="submit" class="btn btn-primary">서명하고 신청</button>
  <?php echo form_close(); ?>
<?php } ?>

<?php if ($can_decide) { ?>
  <h3>승인</h3>
  <?php echo form_open('balance/decide/' . (int) $req['id']); ?>
    <input type="hidden" name="decision" value="approve">
    <?php $this->load->view('balance/_pad', ['pad_label' => '승인자 서명']); ?>
    <button type="submit" class="btn btn-primary">서명하고 승인</button>
  <?php echo form_close(); ?>
  <?php echo form_open('balance/decide/' . (int) $req['id'], ['onsubmit' => "return confirm('반려할까요?')", 'style' => 'margin-top:8px']); ?>
    <input type="hidden" name="decision" value="reject">
    <button type="submit" class="btn">반려</button>
  <?php echo form_close(); ?>
<?php } ?>
</div></div>
