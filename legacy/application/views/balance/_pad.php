<?php
/**
 * bricksum: a signature pad (canvas, pointer events, no library). Fills the hidden input `signature` of the
 * form it sits in with a PNG data URL; the form refuses to submit while the pad is empty.
 * $pad_label: text above the pad.
 */
?>
<div class="bx-sign">
  <p class="bx-sign-label"><?php echo html_escape($pad_label ?? '서명'); ?></p>
  <canvas class="bx-sign-pad" width="480" height="320" aria-label="서명 칸: 마우스나 손가락으로 서명하세요" role="img"></canvas>
  <div><button type="button" class="btn btn-small bx-sign-clear">지우기</button> <span class="muted">마우스나 손가락으로 서명하세요. 그리기 어려우면 종이 신청서로 낼 수 있습니다(핸드북 제11항 ④). 승인자에게 말씀해 주세요.</span></div>
  <input type="hidden" name="signature" value="">
</div>
<script>
(function () {
  var box = document.currentScript.previousElementSibling, canvas = box.querySelector('canvas'),
      input = box.querySelector('input[name=signature]'), ctx = canvas.getContext('2d'), drawing = false, inked = false;
  ctx.lineWidth = 2.2; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#111';
  function pos(e) { var r = canvas.getBoundingClientRect(); return [(e.clientX - r.left) * canvas.width / r.width, (e.clientY - r.top) * canvas.height / r.height]; }
  canvas.addEventListener('pointerdown', function (e) { drawing = true; canvas.setPointerCapture(e.pointerId); var p = pos(e); ctx.beginPath(); ctx.moveTo(p[0], p[1]); e.preventDefault(); });
  canvas.addEventListener('pointermove', function (e) { if (!drawing) return; var p = pos(e); ctx.lineTo(p[0], p[1]); ctx.stroke(); inked = true; e.preventDefault(); });
  ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (t) { canvas.addEventListener(t, function () { drawing = false; }); });
  box.querySelector('.bx-sign-clear').addEventListener('click', function () { ctx.clearRect(0, 0, canvas.width, canvas.height); inked = false; input.value = ''; });
  box.closest('form').addEventListener('submit', function (e) {
    var needs = !this.querySelector('[name=decision]') || this.querySelector('[name=decision]').value === 'approve';
    if (needs && !inked) { e.preventDefault(); alert('서명을 그려 주세요.'); return; }
    if (inked) input.value = canvas.toDataURL('image/png');
  });
})();
</script>
