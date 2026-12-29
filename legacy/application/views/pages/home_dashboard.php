<?php
/**
 * bricksum: the home screen. One question first: how much leave do I have left. Then what needs
 * me (requests to approve), my coming leave, and who is away in the next 14 days.
 * Every value from the database is escaped here.
 */
$ko = $language_code === 'ko';
$t = $ko ? [
    'left' => '남은 %s', 'days' => '일', 'of' => '%s일 중 %s일 사용', 'no_ent' => '부여된 휴가가 없습니다. 인사 담당자가 부여 일수를 넣어야 합니다.',
    'title_left' => '%s님, 남은 %s는 %s일입니다.', 'title_none' => '%s님, 아직 부여된 휴가가 없습니다.',
    'find_wait' => '승인을 기다리는 신청이 %d건 있습니다.', 'find_next' => '다음 휴가는 %s입니다.', 'find_none' => '예정된 휴가가 없습니다.',
    'review' => '검토', 'mine' => '내 예정 휴가', 'all' => '전체 보기', 'none_mine' => '예정된 휴가가 없습니다.', 'request' => '휴가 신청',
    'waiting' => '승인 대기', 'none_wait' => '기다리는 신청이 없습니다.', 'away' => '앞으로 2주, 누가 쉬나요', 'accepted' => '승인됨',
    'pending' => '신청됨', 'dayoff' => '휴무일', 'calendar' => '캘린더', 'balance' => '휴가 현황',
    'status' => [1 => '예정', 2 => '신청됨', 3 => '승인됨'], 'wd' => ['일', '월', '화', '수', '목', '금', '토'], 'date' => 'n월 j일',
] : [
    'left' => '%s left', 'days' => 'days', 'of' => '%2$s of %1$s days taken', 'no_ent' => 'No leave has been entitled yet. HR has to enter your entitled days.',
    'title_left' => '%s, you have %3$s days of %2$s left.', 'title_none' => '%s, no leave has been entitled yet.',
    'find_wait' => '%d requests are waiting for your approval.', 'find_next' => 'Your next leave is %s.', 'find_none' => 'You have no leave planned.',
    'review' => 'Review', 'mine' => 'My coming leave', 'all' => 'View all', 'none_mine' => 'No leave planned.', 'request' => 'Request leave',
    'waiting' => 'Waiting for approval', 'none_wait' => 'Nothing is waiting.', 'away' => 'Who is away, next two weeks', 'accepted' => 'Accepted',
    'pending' => 'Requested', 'dayoff' => 'Day off', 'calendar' => 'Calendar', 'balance' => 'Leave balance',
    'status' => [1 => 'Planned', 2 => 'Requested', 3 => 'Accepted'], 'wd' => ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'], 'date' => 'M j',
];
$num = static fn(float $v): string => rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
$fmt = static fn(string $d): string => date($t['date'], strtotime($d));
$range = static fn(array $r): string => $r['startdate'] === $r['enddate'] ? $fmt($r['startdate']) : $fmt($r['startdate']) . ' – ' . $fmt($r['enddate']);
$name = html_escape(trim($ko ? preg_replace('/\s+\S+$/u', '', $fullname) ?: $fullname : $fullname));
$main = $bx_balances[0] ?? NULL;
$pill = [1 => '', 2 => ' label-warning', 3 => ' label-success'];
$base = base_url();
?>
<h1 class="bx-home-title"><?php echo is_null($main)
    ? sprintf($t['title_none'], $name)
    : sprintf($t['title_left'], $name, html_escape($main['name']), $num($main['left'])); ?></h1>
<p class="bx-home-finding"><?php if ($bx_waiting_count > 0) { ?>
    <a href="<?php echo $base; ?>requests"><?php echo sprintf($t['find_wait'], $bx_waiting_count); ?></a>
<?php } elseif (count($bx_mine) > 0) {
    echo sprintf($t['find_next'], $range($bx_mine[0]));
} else {
    echo $t['find_none'];
} ?></p>

<div class="bx-grid">
  <?php if (count($bx_balances) === 0) { ?>
    <section class="bx-card bx-c12"><h2><?php echo $t['balance']; ?></h2><p class="bx-empty"><?php echo $t['no_ent']; ?></p></section>
  <?php }
  $shown = array_slice($bx_balances, 0, 3);
  $span = count($shown) === 1 ? 12 : (count($shown) === 2 ? 6 : 4);
  foreach ($shown as $b) {
      $pct = $b['entitled'] > 0 ? max(0, min(100, round($b['taken'] / $b['entitled'] * 100))) : 0; ?>
    <section class="bx-card" style="grid-column: span <?php echo $span; ?>;">
      <h2><?php echo sprintf($t['left'], html_escape($b['name'])); ?><a href="<?php echo $base; ?>leaves/counters"><?php echo $t['balance']; ?></a></h2>
      <div class="bx-kpi<?php echo $b['left'] == 0 ? ' is-zero' : ''; ?>"><?php echo $num($b['left']); ?><small><?php echo $t['days']; ?></small></div>
      <div class="bx-kpi-note"><?php echo sprintf($t['of'], $num($b['entitled']), $num($b['taken'])); ?></div>
      <div class="bx-bar" role="img" aria-label="<?php echo sprintf($t['of'], $num($b['entitled']), $num($b['taken'])); ?>"><i style="width: <?php echo $pct; ?>%;"></i></div>
    </section>
  <?php } ?>

  <section class="bx-card <?php echo ($is_manager == TRUE || $bx_balance_waiting > 0 || $bx_to_sign > 0) ? 'bx-c8' : 'bx-c12'; ?>">
    <h2><?php echo $t['mine']; ?><a href="<?php echo $base; ?>leaves"><?php echo $t['all']; ?></a></h2>
    <?php if (count($bx_mine) === 0) { ?>
      <p class="bx-empty"><?php echo $t['none_mine']; ?> <a href="<?php echo $base; ?>leaves/create"><?php echo $t['request']; ?></a></p>
    <?php } else { ?>
      <ul class="bx-rows">
        <?php foreach ($bx_mine as $r) { ?>
          <li><span class="bx-when"><a href="<?php echo $base . 'leaves/leaves/' . (int) $r['id']; ?>"><?php echo $range($r); ?></a></span>
            <span class="bx-what"><?php echo html_escape($r['type']); ?></span>
            <span class="label<?php echo $pill[(int) $r['status']] ?? ''; ?>"><?php echo $t['status'][(int) $r['status']] ?? ''; ?></span>
            <span class="bx-days"><?php echo $num((float) $r['duration']); ?><?php echo $ko ? '일' : ' d'; ?></span></li>
        <?php } ?>
      </ul>
    <?php } ?>
  </section>

  <?php if ($is_manager == TRUE || $bx_balance_waiting > 0 || $bx_to_sign > 0) { ?>
    <section class="bx-card bx-c4">
      <h2><?php echo $is_manager == TRUE ? $t['waiting'] : ($ko ? '내가 할 일' : 'To do'); ?><?php if ($is_manager == TRUE) { ?><a href="<?php echo $base; ?>requests"><?php echo $t['all']; ?></a><?php } ?></h2>
      <?php if (count($bx_waiting) === 0 && $bx_balance_waiting === 0 && $bx_to_sign === 0) { ?>
        <p class="bx-empty"><?php echo $t['none_wait']; ?></p>
      <?php } else { ?>
        <ul class="bx-rows">
          <?php if ($bx_to_sign > 0) { ?>
            <li><span class="bx-what" style="color: inherit;"><?php echo $ko ? '내가 서명할 문서' : 'Documents to sign'; ?>
                <span style="color: var(--muted);">· <?php echo (int) $bx_to_sign; ?><?php echo $ko ? '건' : ''; ?></span></span>
              <a class="btn" href="<?php echo $base; ?>balance"><?php echo $ko ? '확인' : 'Open'; ?></a></li>
          <?php } ?>
          <?php if ($bx_balance_waiting > 0) { ?>
            <li><span class="bx-what" style="color: inherit;"><?php echo $ko ? '연차 이월·선사용' : 'Carry-over / advance'; ?>
                <span style="color: var(--muted);">· <?php echo (int) $bx_balance_waiting; ?><?php echo $ko ? '건' : ''; ?></span></span>
              <a class="btn" href="<?php echo $base; ?>balance/manage?status=pending"><?php echo $t['review']; ?></a></li>
          <?php } ?>
          <?php foreach ($bx_waiting as $r) { ?>
            <li><span class="bx-what" style="color: inherit;"><?php echo html_escape(bx_fullname($r['firstname'], $r['lastname'])); ?>
                <span style="color: var(--muted);">· <?php echo $range($r); ?></span></span>
              <a class="btn" href="<?php echo $base; ?>requests"><?php echo $t['review']; ?></a></li>
          <?php } ?>
        </ul>
      <?php } ?>
    </section>
  <?php } ?>

  <section class="bx-card bx-c12">
    <h2><?php echo $t['away']; ?>
      <span class="bx-legend"><span><i class="is-accepted"></i><?php echo $t['accepted']; ?></span><span><i class="is-pending"></i><?php echo $t['pending']; ?></span><span><i class="is-off"></i><?php echo $t['dayoff']; ?></span>
        <a href="<?php echo $base; ?>calendar/organization"><?php echo $t['calendar']; ?></a></span></h2>
    <?php
    $days = [];
    for ($i = 0; $i < 14; $i++) {
        $days[] = date('Y-m-d', strtotime($bx_today . ' +' . $i . ' days'));
    }
    $byPerson = [];
    foreach ($bx_away as $a) {
        $byPerson[(int) $a['employee']][] = $a;
    } ?>
    <div class="bx-tl">
      <div></div>
      <?php foreach ($days as $i => $d) {
          $cls = (isset($bx_off[$d]) ? ' is-off' : '') . ($d === $bx_today ? ' is-today' : '') . ($i >= 7 ? ' bx-week2' : ''); ?>
        <div class="bx-tl-head bx-tl-cell<?php echo $cls; ?>" title="<?php echo html_escape($bx_off[$d] ?? ''); ?>"><span><?php echo $t['wd'][(int) date('w', strtotime($d))]; ?></span><b><?php echo (int) date('j', strtotime($d)); ?></b></div>
      <?php }
      foreach ($bx_people as $p) { ?>
        <div class="bx-tl-name"><?php echo html_escape(bx_fullname($p['firstname'], $p['lastname'])); ?></div>
        <?php foreach ($days as $i => $d) {
            $cls = (isset($bx_off[$d]) ? ' is-off' : '') . ($d === $bx_today ? ' is-today' : '') . ($i >= 7 ? ' bx-week2' : '');
            $mark = '';
            foreach (($byPerson[(int) $p['id']] ?? []) as $a) {
                if ($a['startdate'] <= $d && $a['enddate'] >= $d && !isset($bx_off[$d])) {
                    $mark = '<span class="bx-leave' . ((int) $a['status'] === 2 ? ' is-pending' : '')
                        . ($a['startdate'] === $d || $i === 0 ? ' is-start' : '') . ($a['enddate'] === $d || $i === 13 ? ' is-end' : '')
                        . '" title="' . ((int) $a['status'] === 2 ? $t['pending'] : $t['accepted']) . '"></span>';
                    if ((int) $a['status'] === 3) {
                        break;
                    }
                }
            } ?>
          <div class="bx-tl-cell<?php echo $cls; ?>"><?php echo $mark; ?></div>
        <?php }
      } ?>
    </div>
  </section>
</div>
