<?php
/**
 * bricksum: carry-over and next-year-leave-early requests, list and new request (controllers/Balance.php).
 */
$kind = ['carryover' => '이월', 'advance' => '차년도 선사용'];
$state = ['unsigned' => '서명 대기', 'pending' => '승인 대기', 'approved' => '승인됨', 'rejected' => '반려됨'];
$days = fn($d) => rtrim(rtrim(number_format((float) $d, 1, '.', ''), '0'), '.') . '일';
$when = fn($r) => $r['startdate'] ? html_escape($r['startdate'] . ($r['enddate'] && $r['enddate'] !== $r['startdate'] ? ' ~ ' . $r['enddate'] : '')) : '—';
$table = function (array $rows, bool $withName) use ($kind, $state, $days, $when) { ?>
<table class="table table-bordered table-condensed bx-balance-list">
  <thead><tr><th>#</th><?php if ($withName) { ?><th>신청자</th><?php } ?><th>종류</th><th>일수</th><th>사용 날짜</th><th>상태</th><th>신청일</th><th>서명</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r) { ?>
    <tr>
      <td><a href="<?php echo base_url() . 'balance/view/' . (int) $r['id']; ?>"><?php echo (int) $r['id']; ?></a></td>
      <?php if ($withName) { ?><td><a href="<?php echo base_url() . 'balance/view/' . (int) $r['id']; ?>"><?php echo html_escape(bx_fullname($r['firstname'], $r['lastname'])); ?></a></td><?php } ?>
      <td><?php echo $kind[$r['kind']] ?? html_escape($r['kind']); ?></td>
      <td><?php echo $days($r['days']); ?></td>
      <td><?php echo $when($r); ?></td>
      <td><?php echo $state[$r['status']] ?? html_escape($r['status']); ?></td>
      <td><?php echo html_escape(substr($r['created_at'], 0, 10)); ?></td>
      <td><?php echo ($r['employee_signed_at'] ? '신청자 ✓' : '신청자 —') . ' · ' . ($r['approver_signed_at'] ? '승인자 ✓' : '승인자 —'); ?></td>
    </tr>
  <?php } ?>
  </tbody>
</table>
<?php }; ?>
<div class="row-fluid"><div class="span12">
<h2>연차 이월·선사용</h2>
<?php echo $flash_partial_view; ?>

<p>
  사용 가능한 연차 <strong><?php echo $days($credit); ?></strong> ·
  차년도 선사용 누적 <strong><?php echo $days($outstanding); ?></strong> / <?php echo $days($limit); ?> (진행 중인 신청 포함)
</p>
<ul class="muted">
  <li><strong>이월</strong>: 사용기한 전에, 남은 연차를 수당 대신 다음 1년으로 넘깁니다(연차휴가 이월 합의서, 핸드북 제6항). 승인되면 다음 기간 부여 일수에 더해집니다.</li>
  <li><strong>차년도 선사용</strong>: 지금 연차가 부족할 때, 차년도에 생길 연차를 누적 7일까지 먼저 씁니다(차년도 연차 사용 신청서, 제7항·제8항). 승인되면 지금 기간에 더해지고 다음 기간에서 같은 일수가 차감됩니다. 승인 후 휴가는 평소처럼 신청합니다.</li>
  <li>종이 양식 대신 여기서 전자서명합니다. 신청 내용과 서명은 jorani에 보관되고, 각 신청을 누르면 서명된 문서를 볼 수 있습니다.</li>
</ul>
<?php if (!$approver_set) { ?><div class="alert">승인자가 설정되지 않아 신청을 처리할 수 없습니다. 관리자에게 알려주세요.</div><?php } ?>

<h3>신청</h3>
<?php echo form_open('balance/create', ['class' => 'bx-balance-form']); ?>
  <div class="form-inline">
    <select name="kind" required aria-label="종류">
      <option value="advance">차년도 선사용</option>
      <option value="carryover">이월</option>
    </select>
    <input type="number" name="days" min="0.5" max="25" step="0.5" value="1" class="input-mini" required aria-label="일수"> 일
    <input type="date" name="startdate" aria-label="사용할 날짜(선사용)">
    <input type="date" name="enddate" aria-label="종료일(선사용)">
    <input type="text" name="reason" maxlength="500" class="input-xlarge" placeholder="사유(선택)">
  </div>
  <p class="muted">날짜는 차년도 선사용일 때 쓸 날짜입니다(선택). 이월은 일수만 넣습니다. 서명하면 위 내용으로 합의서·신청서가 만들어집니다.</p>
  <?php $this->load->view('balance/_pad', ['pad_label' => '신청자 서명']); ?>
  <button type="submit" class="btn btn-primary">서명하고 신청</button>
<?php echo form_close(); ?>

<?php if ($all) { ?>
<h3>전체 신청 이력<?php echo $is_approver ? ' (승인자)' : ''; ?></h3>
<?php $table($all, true); } ?>

<h3>내 신청</h3>
<?php if (!$mine) { ?><p>신청 내역이 없습니다.</p><?php } else { $table($mine, false); } ?>
</div></div>
