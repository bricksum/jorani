<?php
/**
 * bricksum: carry-over and next-year-leave-early requests — summary, documents to sign, the rules, a new
 * request (sent straight to the approver). Approvals live on balance/manage (HR menu).
 */
$kind = ['carryover' => '이월', 'advance' => '차년도 선사용', 'settlement' => '퇴직 정산 동의서'];
$state = ['unsigned' => '서명 대기', 'pending' => '승인 대기', 'approved' => '승인됨', 'rejected' => '반려됨', 'agreed' => '동의함', 'declined' => '동의 안 함', 'revoked' => '승인 취소됨', 'withdrawn' => '철회', 'expired' => '만료', 'recalled' => '회수'];
$next = fn($r) => ['unsigned' => $r['kind'] === 'settlement' ? '본인 서명(동의)' : '본인 서명', 'pending' => '승인자 서명'][$r['status']] ?? '—';
$days = fn($d) => rtrim(rtrim(number_format((float) $d, 1, '.', ''), '0'), '.') . '일';
$table = function (array $rows, bool $withName) use ($kind, $state, $days, $next) { ?>
<div class="bx-scroll-x"><table class="table table-bordered table-condensed bx-balance-list">
  <thead><tr><th>#</th><?php if ($withName) { ?><th>신청자</th><?php } ?><th>종류</th><th>일수</th><th>상태</th><th>다음 차례</th><th>작성일</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r) { ?>
    <tr>
      <td><a href="<?php echo base_url() . 'balance/view/' . (int) $r['id']; ?>"><?php echo (int) $r['id']; ?></a></td>
      <?php if ($withName) { ?><td><a href="<?php echo base_url() . 'balance/view/' . (int) $r['id']; ?>"><?php echo html_escape(bx_fullname($r['firstname'], $r['lastname'])); ?></a></td><?php } ?>
      <td><?php echo $kind[$r['kind']] ?? html_escape($r['kind']); ?></td>
      <td><?php echo $days($r['days']); ?></td>
      <td><span class="bx-pill"><?php echo $state[$r['status']] ?? html_escape($r['status']); ?></span></td>
      <td><?php echo html_escape($next($r)); ?></td>
      <td><?php echo html_escape(substr($r['created_at'], 0, 10)); ?></td>
    </tr>
  <?php } ?>
  </tbody>
</table></div>
<?php }; ?>
<div class="row-fluid"><div class="span12 bx-balance">
<h2>연차 이월·선사용</h2>
<?php echo $flash_partial_view; ?>

<div class="bxb-cards">
  <div class="bxb-card"><p class="bxb-card-label">지금 쓸 수 있는 연차</p><p class="bxb-card-value"><?php echo $days($credit); ?></p></div>
  <div class="bxb-card"><p class="bxb-card-label">차년도 선사용 누적 (한도 <?php echo $days($limit); ?>)</p><p class="bxb-card-value"><?php echo $days($advance_approved); ?></p><p class="bxb-card-note">승인된 일수 · 진행 중 <?php echo $days($outstanding - $advance_approved); ?> · 이번 기간에 더해진 <?php echo $days($advanced_now); ?></p></div>
  <?php if ($periods) { ?>
  <div class="bxb-card bxb-card-wide"><p class="bxb-card-label">연차 기간 <span class="muted">(입사일 기준)</span></p>
    <dl class="bx-periods">
      <dt>이번</dt><dd><?php echo html_escape($periods[0]); ?> ~<br><?php echo html_escape($periods[1]); ?></dd>
      <dt>다음</dt><dd><?php echo html_escape($periods[2]); ?> ~<br><?php echo html_escape($periods[3]); ?></dd>
    </dl></div>
  <?php } ?>
</div>

<?php if ($to_sign) { ?>
<div class="bx-tosign">
  <h3>서명할 문서 <span class="bx-count"><?php echo count($to_sign); ?></span></h3>
  <ul>
  <?php foreach ($to_sign as $r) { ?>
    <li><a class="btn btn-primary btn-small" href="<?php echo base_url() . 'balance/view/' . (int) $r['id']; ?>">확인하고 서명</a>
      #<?php echo (int) $r['id']; ?> <?php echo html_escape(Balance::title($r)); ?><?php echo $r['kind'] === 'settlement' && $r['amount'] ? ' · ' . number_format((int) $r['amount']) . '원' : ''; ?></li>
  <?php } ?>
  </ul>
</div>
<?php } ?>
<?php if (!$approver_set) { ?><div class="alert">승인자가 설정되지 않아 신청을 처리할 수 없습니다. 관리자에게 알려주세요.</div><?php } ?>
<?php $this->load->view('balance/_rules'); ?>
<?php $bxTab = $tab ?: ($mine ? 'mine' : 'advance'); ?>
<nav class="bx-tabs" role="tablist">
  <a href="?tab=mine" data-tab="mine" role="tab">내 신청</a>
  <a href="?tab=advance" data-tab="advance" role="tab">차년도 선사용 신청서</a>
  <a href="?tab=carryover" data-tab="carryover" role="tab">이월 신청서</a>
</nav>
<section class="bx-panel bx-tabpane" data-pane="mine">
  <?php if (!$mine) { ?><p class="muted">신청 내역이 없습니다.</p><?php } else { $table($mine, false); } ?>
</section>
<section class="bx-panel bx-tabpane" data-pane="new">
  <p class="muted">작성하고 서명하면 승인자(<?php echo $approver_name !== '' ? html_escape($approver_name) : '미지정'; ?>)에게 바로 갑니다. 연차를 <strong>수당으로 받고 싶으면 아무것도 신청하지 않으면 됩니다.</strong></p>
  <?php echo form_open('balance/create', ['class' => 'bx-form', 'id' => 'bxNewRequest']); ?>
    <?php // The tab picks the kind (the radios stay as the form field, hidden). ?>
    <span hidden><input type="radio" name="kind" value="advance" checked><input type="radio" name="kind" value="carryover"></span>
    <p class="bx-kind-note" data-for="advance"><strong>차년도 선사용</strong> — 다음 연차 기간(<?php echo $periods ? html_escape($periods[2] . ' ~ ' . $periods[3]) : ''; ?>)의 연차를 <strong>이번 연차 기간(<?php echo $periods ? html_escape($periods[0] . ' ~ ' . $periods[1]) : ''; ?>)으로 당겨</strong> 씁니다. 누적 7일까지입니다.</p>
    <?php if ($credit > 0) { ?><p class="bx-warn" data-for="advance">지금 쓸 수 있는 연차가 <?php echo $days($credit); ?> 남아 있습니다. 선사용은 연차가 부족할 때 쓰는 제도라(제7항), 남은 연차를 먼저 쓰는 것이 원칙입니다. 그래도 필요하면 신청할 수 있고 승인자가 판단합니다.</p><?php } ?>
    <p class="bx-kind-note" data-for="carryover" hidden><strong>이월</strong> — 이번 연차 기간(<?php echo $periods ? html_escape($periods[0] . ' ~ ' . $periods[1]) : ''; ?>)에 남은 연차를 수당 대신 <strong>다음 연차 기간(<?php echo $periods ? html_escape($periods[2] . ' ~ ' . $periods[3]) : ''; ?>)으로 넘깁니다.</strong></p>
    <div class="bx-field">
      <label for="bxDays"><span data-for="advance">이번 연차 기간으로 당겨 쓸 일수</span><span data-for="carryover" hidden>다음 연차 기간으로 넘길 일수</span></label>
      <input id="bxDays" type="number" name="days" min="0.5" max="25" step="0.5" value="1" class="input-mini" required> <span class="muted">일 (0.5일 단위)</span>
      <p class="muted" data-for="advance">승인되면 이번 기간에 더해지고 다음 기간에서 같은 일수가 빠집니다. 휴가 자체는 승인 뒤 평소처럼 「휴가 신청」으로 등록합니다.</p>
      <p class="muted" data-for="carryover" hidden>지금 이월할 수 있는 일수는 <strong><?php echo $days($carryable); ?></strong>입니다<?php echo $carryable < $credit ? ' (쓸 수 있는 연차 ' . $days($credit) . '에서 진행 중인 이월과 당겨 쓴 선사용 일수를 뺀 값)' : ''; ?>. 이월이 승인되면 그 일수는 이번 기간에 쓸 수 없게 됩니다.</p>
    </div>
    <div class="bx-field" data-for="carryover" hidden>
      <label class="checkbox bx-choice"><input type="checkbox" name="choice_ack" value="1"> 남은 연차를 사용기한 뒤 <strong>수당으로 받을 수 있음</strong>을 알고, 수당 대신 이월하는 것을 본인이 선택합니다.</label>
    </div>
    <div class="bx-field">
      <label>신청서 미리보기 <span class="muted">(서명하면 이 내용으로 만들어집니다)</span></label>
      <div class="bx-doc bx-preview" id="bxPreview" aria-live="polite">불러오는 중…</div>
    </div>
    <div class="bx-field" data-for="advance">
      <label for="bxReason">사유 (선택) <span class="muted">— 입력하면 위 신청서 마지막 항목에 들어갑니다</span></label>
      <input id="bxReason" type="text" name="reason" maxlength="500" class="input-xxlarge">
    </div>
    <?php $this->load->view('balance/_pad', ['pad_label' => '신청자 서명 — 서명하면 위 내용으로 합의서·신청서가 만들어집니다']); ?>
    <button type="submit" class="btn btn-primary">서명하고 신청</button>
  <?php echo form_close(); ?>
</section>

</div></div>
<script>
  // Tabs: one pane at a time; ?tab= keeps the choice across a reload or a form redirect.
  (function () {
    var current = <?php echo json_encode($bxTab); ?>;
    function show(t) {
      var pane = t === 'mine' ? 'mine' : 'new';
      document.querySelectorAll('.bx-tabpane').forEach(function (p) { p.hidden = p.getAttribute('data-pane') !== pane; });
      if (pane === 'new') { // the two form tabs share one form: the tab sets its kind
        var radio = document.querySelector('#bxNewRequest input[name=kind][value=' + t + ']');
        radio.checked = true; radio.dispatchEvent(new Event('change'));
      }
      document.querySelectorAll('.bx-tabs a').forEach(function (a) { var on = a.getAttribute('data-tab') === t; a.classList.toggle('is-active', on); a.setAttribute('aria-selected', on); });
    }
    document.querySelectorAll('.bx-tabs a').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); show(a.getAttribute('data-tab')); history.replaceState(null, '', '?tab=' + a.getAttribute('data-tab')); }); });
    show(current);
  })();
</script>
<script>
  // Show only the parts of the chosen kind, and the document it would create (balance/preview).
  (function () {
    var form = document.getElementById('bxNewRequest'), preview = document.getElementById('bxPreview'), timer;
    function load() {
      var kind = form.querySelector('input[name=kind]:checked').value, days = form.querySelector('input[name=days]').value || '1',
          reason = kind === 'advance' ? (form.querySelector('input[name=reason]').value || '') : '';
      fetch('<?php echo base_url(); ?>balance/preview?kind=' + encodeURIComponent(kind) + '&days=' + encodeURIComponent(days) + '&reason=' + encodeURIComponent(reason), { credentials: 'same-origin' })
        .then(function (r) {
          // An expired session redirects to the login page (HTML): say so instead of printing it.
          if (r.redirected || (r.headers.get('Content-Type') || '').indexOf('text/plain') !== 0) { return Promise.reject('login'); }
          return r.ok ? r.text() : Promise.reject();
        })
        .then(function (t) { preview.textContent = t; })
        .catch(function (e) {
          preview.textContent = e === 'login' ? '로그인이 만료되었습니다. 페이지를 새로고침해 다시 로그인해 주세요.' : '미리보기를 불러오지 못했습니다.';
        });
    }
    function sync() {
      var kind = form.querySelector('input[name=kind]:checked').value;
      form.querySelectorAll('[data-for]').forEach(function (el) { el.hidden = el.getAttribute('data-for') !== kind; });
      // What the server would refuse is refused here first, so the drawn signature is not lost to a redirect.
      var left = kind === 'carryover' ? <?php echo json_encode($carryable); ?> : <?php echo json_encode(max(0, $limit - $outstanding)); ?>;
      form.querySelector('input[name=days]').max = Math.max(0.5, left);
      form.querySelector('input[name=choice_ack]').required = kind === 'carryover';
      load();
    }
    form.querySelectorAll('input[name=kind]').forEach(function (r) { r.addEventListener('change', sync); });
    ['days', 'reason'].forEach(function (n) { form.querySelector('input[name=' + n + ']').addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(load, 300); }); });
    sync();
  })();
</script>
