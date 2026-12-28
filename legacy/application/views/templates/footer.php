<?php
/**
 * This view is included into all desktop full views. It contains the footer of the application.
 * 
 * @license    http://opensource.org/licenses/MIT MIT
 * @link       https://github.com/jorani/jorani
 * @since      0.1.0
 */
?>

</div><!-- /container -->
<div id="push"></div>
</div><!-- /wrap -->
</div>

<script>
  // bricksum: every DataTable, after each draw: no length menu or pager when everything fits on one page,
  // and a numeric column's header aligns with its right-aligned figures (cells marked td.num)
  if (window.jQuery) {
    jQuery(document).on('draw.dt', function (e, settings) {
      if (!jQuery.fn.dataTable) return;
      var api = new jQuery.fn.dataTable.Api(settings), info = api.page.info();
      jQuery(api.table().container()).toggleClass('bx-one-page', info.pages <= 1)
        .toggleClass('bx-few-rows', info.recordsTotal <= 10);
      api.columns().every(function () {
        if (jQuery(this.nodes()).filter('.num').length) jQuery(this.header()).addClass('num');
      });
    });
    // icon-only row actions: each gets its title as an accessible name, and Delete moves to the end
    function bxRowIcons(root) {
      jQuery(root).find('td .pull-right').not('.bx-row-icons').each(function () {
        var box = jQuery(this).addClass('bx-row-icons');
        box.contents().filter(function () { return this.nodeType === 3; }).remove();
        box.children('a, button').each(function () {
          var el = jQuery(this);
          if (!el.attr('aria-label') && el.attr('title') && jQuery.trim(el.text()) === '') el.attr('aria-label', el.attr('title'));
        });
        box.children('a, button').filter(function () {
          return jQuery(this).is('.confirm-delete') || jQuery(this).find('.mdi-delete').length > 0
            || /^(삭제|delete)$/i.test(jQuery.trim(jQuery(this).attr('title') || ''));
        }).appendTo(box);
      });
    }
    jQuery(function () { bxRowIcons(document); });
    jQuery(document).on('draw.dt', function (e) { bxRowIcons(e.target); });
    // a delete confirmation names the item: the row the click came from gives its first text cell
    // (with the family name when the next column holds it); bootbox confirms are left as they are
    var bxRowName = '';
    jQuery(document).on('mousedown touchstart keydown', 'a, button', function () { // before any click handler opens the dialog
      var cells = jQuery(this).closest('table tbody tr').children('td'), name = '';
      cells.each(function (i) {
        var t = jQuery.trim(jQuery(this).text());
        if (name === '' && t !== '' && !/^\d+$/.test(t)) {
          name = t;
          var next = jQuery.trim(cells.eq(i + 1).text()), head = jQuery.trim(jQuery(this).closest('table').find('thead th').eq(i + 1).text());
          if (next && /^(성|Lastname|Last name)$/i.test(head)) {
            name = /[\uac00-\ud7a3]/.test(name + next) ? next + name : name + ' ' + next;
          }
        }
      });
      bxRowName = name;
    });
    jQuery(document).on('show', '.modal', function (e) {
      if (e.target !== this || !/delete/i.test(this.id) || !bxRowName) return;
      var body = jQuery(this).find('.modal-body').first();
      body.find('.bx-confirm-name').remove();
      body.prepend(jQuery('<p class="bx-confirm-name"></p>').text(bxRowName));
    });
  }
</script>
<script>
  // bricksum: the page guide behind the question-mark icon (libraries/Help.php) opens in place.
  jQuery(function ($) {
    // A page's one-line description right under its heading goes into the guide too, shown on click only.
    $('h2, h3').has('[data-bx-help]').each(function () {
      var help = $(this).find('[data-bx-help]').first(), next = $(this).next('p');
      if (!next.length || next.find('input, select, textarea, button, form, a').length) return;
      var text = $.trim(next.text());
      if (text) help.attr('data-content', text + '\n\n' + help.attr('data-content'));
      next.remove();
    });
    $('[data-bx-help]').popover({ trigger: 'click', placement: 'bottom', html: false, container: 'body' });
    $(document).on('click', function (e) {
      if (!$(e.target).closest('[data-bx-help], .popover').length) $('[data-bx-help]').popover('hide');
    });
    $(document).on('keyup', function (e) { if (e.keyCode === 27) $('[data-bx-help]').popover('hide'); });
  });
</script>
<?php echo debugbar_footer(); ?>
</body>

</html>