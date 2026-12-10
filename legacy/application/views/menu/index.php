<?php
/**
 * This view contains the menu of the application
 * 
 * @license https://opensource.org/licenses/MIT MIT
 * @link https://github.com/jorani/jorani
 * @since         0.1.0
 */

CI_Controller::get_instance()->load->helper('language');
$this->lang->load('menu', $language); ?>

<?php if ($this->config->item('ldap_enabled') === FALSE) { ?>
  <div id="frmChangeMyPwd" class="modal hide fade">
    <div class="modal-header">
      <button type="button" class="close" data-dismiss="modal">&times;</button>
      <h3><?php echo lang('menu_password_popup_title'); ?></h3>
    </div>
    <div class="modal-body" id="frmChangeMyPwdBody">
      <img src="<?php echo base_url(); ?>assets/images/loading.gif">
    </div>
    <div class="modal-footer">
      <button class="btn" data-dismiss="modal"><?php echo lang('menu_password_popup_button_cancel'); ?></button>
    </div>
  </div>

  <script type="text/javascript">
    $(function () {
      //Popup change password
      $("#cmdChangePassword").click(function () {
        $("#frmChangeMyPwd").modal('show');
        $("#frmChangeMyPwdBody").load('<?php echo base_url(); ?>users/reset/<?php echo $user_id; ?>');
      });

    });
  </script>
<?php } ?>

<?php
// bricksum: a labelled sidebar in place of upstream's top navbar. Same destinations and the same
// permission checks; groups fold, and the group holding the current page is open.
$bxKo = ($language_code ?? 'en') === 'ko';
$bxOvertime = $this->config->item('disable_overtime') === FALSE;
$bxGlobalCals = ($is_hr == TRUE) || ($is_admin == TRUE) || ($this->config->item('hide_global_cals_to_users') === FALSE);
$bxGroups = [];
$bxGroups[] = [lang('menu_requests_leaves'), TRUE, [
    ['leaves/counters', lang('menu_leaves_counters'), 0],
    ['leaves', lang('menu_leaves_list_requests'), 0],
]];
if ($is_manager == TRUE) {
    $items = [['requests', lang('menu_validation_leaves'), (int) $requested_leaves_count]];
    if ($bxOvertime) $items[] = ['overtime', lang('menu_validation_overtime'), (int) $requested_extra_count];
    $items[] = ['requests/collaborators', lang('menu_validation_collaborators'), 0];
    $items[] = ['requests/delegations', lang('menu_validation_delegations'), 0];
    $items[] = ['requests/balance', lang('menu_hr_report_leave_balance'), 0];
    $bxGroups[] = [lang('menu_validation_title'), TRUE, $items];
}
$items = [['calendar/individual', lang('menu_calendar_individual'), 0], ['calendar/year', lang('menu_calendar_year'), 0]];
if ($this->config->item('disable_workmates_calendar') == FALSE) $items[] = ['calendar/workmates', lang('menu_calendar_workmates'), 0];
if ($is_manager == TRUE) $items[] = ['calendar/collaborators', lang('menu_calendar_collaborators'), 0];
if ($bxGlobalCals) {
    if ($this->config->item('disable_department_calendar') == FALSE) $items[] = ['calendar/department', lang('menu_calendar_department'), 0];
    $items[] = ['calendar/organization', lang('menu_calendar_organization'), 0];
    $items[] = ['calendar/tabular', lang('menu_calendar_tabular'), 0];
}
$bxGroups[] = [lang('menu_calendar_title'), TRUE, $items];
if ($bxOvertime) {
    $bxGroups[] = [lang('menu_requests_overtime'), FALSE, [
        ['extra', lang('menu_requests_list_extras'), 0],
        ['extra/create', lang('menu_requests_request_extra'), 0],
    ]];
}
if ($is_hr == TRUE) {
    $bxGroups[] = [lang('menu_hr_title'), FALSE, [
        ['hr/employees', lang('menu_hr_list_employees'), 0],
        ['organization', lang('menu_hr_list_organization'), 0],
        ['contracts', lang('menu_hr_list_contracts'), 0],
        ['positions', lang('menu_hr_list_positions'), 0],
        ['reports/balance', lang('menu_hr_report_leave_balance'), 0],
        ['reports/leaves', lang('menu_hr_report_leaves'), 0],
        ['reports', lang('menu_hr_reports_divider'), 0],
    ]];
}
if (($is_hr == TRUE) || ($is_admin == TRUE)) {
    $items = [['users', lang('menu_admin_list_users'), 0], ['leavetypes', lang('menu_hr_list_leaves_type'), 0],
        ['admin/diagnostic', lang('menu_admin_diagnostic'), 0]];
    if ($is_admin == TRUE) {
        $items[] = ['admin/settings', lang('menu_admin_settings'), 0];
        $items[] = ['admin/oauthclients', lang('menu_admin_oauth_clients'), 0];
    }
    $bxGroups[] = [lang('menu_admin_title'), FALSE, $items];
}
// The current page is the nav path that is the longest prefix of the URI
$bxUri = trim(uri_string(), '/');
$bxActive = $bxUri === 'home' || $bxUri === '' ? 'home' : '';
foreach ($bxGroups as $g) {
    foreach ($g[2] as $it) {
        if (($bxUri === $it[0] || strpos($bxUri, $it[0] . '/') === 0) && strlen($it[0]) > strlen($bxActive) && $bxActive !== 'home') {
            $bxActive = $it[0];
        }
    }
}
$urlLogout = $this->config->item('saml_enabled') === TRUE ? 'api/slo' : 'session/logout';
?>
<input type="checkbox" id="bxNavToggle" class="bx-nav-toggle" aria-hidden="true">
<header class="bx-topbar">
  <label for="bxNavToggle" class="bx-topbar-menu" aria-label="<?php echo $bxKo ? '메뉴' : 'Menu'; ?>"><i class="mdi mdi-menu"></i></label>
  <a href="<?php echo base_url(); ?>home" class="bx-brand"><span class="bx-mark" aria-hidden="true"></span><?php echo $bxKo ? 'Bricksum 휴가' : 'Bricksum Leave'; ?></a>
</header>
<nav class="bx-side" aria-label="<?php echo $bxKo ? '주 메뉴' : 'Main'; ?>">
  <a href="<?php echo base_url(); ?>home" class="bx-brand"><span class="bx-mark" aria-hidden="true"></span><?php echo $bxKo ? 'Bricksum 휴가' : 'Bricksum Leave'; ?></a>
  <a class="bx-new" href="<?php echo base_url(); ?>leaves/create"><i class="mdi mdi-plus"></i><?php echo lang('menu_leaves_request_button'); ?></a>
  <a class="bx-item<?php echo $bxActive === 'home' ? ' is-active' : ''; ?>" href="<?php echo base_url(); ?>home"><?php echo $bxKo ? '홈' : 'Home'; ?></a>
  <?php foreach ($bxGroups as $g) {
      $open = $g[1];
      foreach ($g[2] as $it) { if ($it[0] === $bxActive) $open = TRUE; } ?>
    <details class="bx-group"<?php echo $open ? ' open' : ''; ?>>
      <summary><?php echo html_escape($g[0]); ?></summary>
      <?php foreach ($g[2] as $it) { ?>
        <a class="bx-item<?php echo $it[0] === $bxActive ? ' is-active' : ''; ?>" href="<?php echo base_url() . $it[0]; ?>"<?php echo $it[0] === $bxActive ? ' aria-current="page"' : ''; ?>><span><?php echo html_escape($it[1]); ?></span><?php if ($it[2] > 0) { ?><span class="bx-count"><?php echo (int) $it[2]; ?></span><?php } ?></a>
      <?php } ?>
    </details>
  <?php } ?>
  <div class="bx-user">
    <a class="bx-item" href="<?php echo base_url(); ?>users/myprofile" title="<?php echo lang('menu_banner_tip_myprofile'); ?>"><i class="mdi mdi-account-circle-outline"></i><span><?php echo html_escape($fullname); ?></span></a>
    <?php if ($this->config->item('ldap_enabled') === FALSE && $this->config->item('saml_enabled') === FALSE) { ?>
      <a class="bx-item" href="#" id="cmdChangePassword"><i class="mdi mdi-lock-outline"></i><span><?php echo lang('menu_banner_tip_reset'); ?></span></a>
    <?php } ?>
    <a class="bx-item" href="<?php echo base_url() . $urlLogout; ?>"><i class="mdi mdi-logout"></i><span><?php echo lang('menu_banner_logout'); ?></span></a>
  </div>
</nav>
<label for="bxNavToggle" class="bx-scrim" aria-hidden="true"></label>

<div id="wrap">
  <div class="container-fluid">
    <div class="row-fluid">
      <div class="span12 bx-top-spacer"></div>
    </div>