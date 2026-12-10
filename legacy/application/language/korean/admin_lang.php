<?php
/**
 * Translation file
 * 
 * @license https://opensource.org/licenses/MIT MIT
 * @link https://github.com/jorani/jorani
 * @since         0.4.6
 */

$lang['admin_diagnostic_title'] = '데이터 및 설정 진단';
$lang['admin_diagnostic_description'] = '설정 및 데이터 문제 감지';
$lang['admin_diagnostic_no_error'] = '오류 없음';

$lang['admin_diagnostic_requests_tab'] = '휴가 신청';
$lang['admin_diagnostic_requests_description'] = '승인되었으나 중복된 휴가 신청';
$lang['admin_diagnostic_requests_thead_id'] = 'ID';
$lang['admin_diagnostic_requests_thead_employee'] = '직원';
$lang['admin_diagnostic_requests_thead_start_date'] = '시작일';
$lang['admin_diagnostic_requests_thead_status'] = '상태';
$lang['admin_diagnostic_requests_thead_type'] = '유형';

$lang['admin_diagnostic_datetype_tab'] = '오후/오전';
$lang['admin_diagnostic_datetype_description'] = '시작/종료 구분이 잘못된 휴가 신청입니다.';
$lang['admin_diagnostic_datetype_thead_id'] = 'ID';
$lang['admin_diagnostic_datetype_thead_employee'] = '직원';
$lang['admin_diagnostic_datetype_thead_start_date'] = '날짜';
$lang['admin_diagnostic_datetype_thead_start_type'] = '시작';
$lang['admin_diagnostic_datetype_thead_end_type'] = '종료';
$lang['admin_diagnostic_datetype_thead_status'] = '상태';

$lang['admin_diagnostic_entitlements_tab'] = '부여 일수';
$lang['admin_diagnostic_entitlements_description'] = '부여 기간이 1년을 초과하는 휴가 규칙 및 직원 목록입니다.';
$lang['admin_diagnostic_entitlements_thead_id'] = 'ID';
$lang['admin_diagnostic_entitlements_thead_type'] = '유형';
$lang['admin_diagnostic_entitlements_thead_name'] = '이름';
$lang['admin_diagnostic_entitlements_thead_start_date'] = '시작일';
$lang['admin_diagnostic_entitlements_thead_end_date'] = '종료일';
$lang['admin_diagnostic_entitlements_type_contract'] = '휴가 규칙';
$lang['admin_diagnostic_entitlements_type_employee'] = '직원';
$lang['admin_diagnostic_entitlements_deletion_problem'] = '데이터베이스에서 삭제가 완료되지 않았습니다.';

$lang['admin_diagnostic_daysoff_tab'] = '비근무일';
$lang['admin_diagnostic_daysoff_description'] = '비근무 시간이 지정된 일수(휴가 규칙별)입니다.';
$lang['admin_diagnostic_daysoff_thead_id'] = 'ID';
$lang['admin_diagnostic_daysoff_thead_name'] = '이름';
$lang['admin_diagnostic_daysoff_thead_ym1'] = '작년';
$lang['admin_diagnostic_daysoff_thead_y'] = '올해';
$lang['admin_diagnostic_daysoff_thead_yp1'] = '내년';

$lang['admin_diagnostic_overtime_tab'] = '초과 근무';
$lang['admin_diagnostic_overtime_description'] = '기간이 음수인 초과 근무 신청';
$lang['admin_diagnostic_overtime_thead_id'] = 'ID';
$lang['admin_diagnostic_overtime_thead_employee'] = '직원';
$lang['admin_diagnostic_overtime_thead_date'] = '날짜';
$lang['admin_diagnostic_overtime_thead_duration'] = '기간';
$lang['admin_diagnostic_overtime_thead_status'] = '상태';

$lang['admin_diagnostic_contract_tab'] = '휴가 규칙';
$lang['admin_diagnostic_contract_description'] = '사용되지 않는 휴가 규칙입니다(중복된 휴가 규칙이 아닌지 확인하십시오).';
$lang['admin_diagnostic_contract_thead_id'] = 'ID';
$lang['admin_diagnostic_contract_thead_name'] = '이름';

$lang['admin_diagnostic_balance_tab'] = '잔여 일수';
$lang['admin_diagnostic_balance_description'] = '부여 일수가 없는 휴가 신청입니다.';
$lang['admin_diagnostic_balance_thead_id'] = 'ID';
$lang['admin_diagnostic_balance_thead_employee'] = '직원';
$lang['admin_diagnostic_balance_thead_contract'] = '휴가 규칙';
$lang['admin_diagnostic_balance_thead_start_date'] = '시작일';
$lang['admin_diagnostic_balance_thead_status'] = '상태';

$lang['admin_diagnostic_overlapping_tab'] = '기간 중복';
$lang['admin_diagnostic_overlapping_description'] = '두 연간 기간에 걸쳐 있는 휴가 신청입니다.';
$lang['admin_diagnostic_overlapping_thead_id'] = 'ID';
$lang['admin_diagnostic_overlapping_thead_employee'] = '직원';
$lang['admin_diagnostic_overlapping_thead_contract'] = '휴가 규칙';
$lang['admin_diagnostic_overlapping_thead_start_date'] = '시작일';
$lang['admin_diagnostic_overlapping_thead_end_date'] = '종료일';
$lang['admin_diagnostic_overlapping_thead_status'] = '상태';

$lang['admin_oauthclients_title'] = 'OAuth 클라이언트 및 세션';
$lang['admin_oauthclients_tab_clients'] = '클라이언트';
$lang['admin_oauthclients_tab_clients_description'] = 'REST API 사용이 허용된 클라이언트 목록';
$lang['admin_oauthclients_thead_tip_edit'] = '클라이언트 수정';
$lang['admin_oauthclients_thead_tip_delete'] = '클라이언트 삭제';
$lang['admin_oauthclients_button_add'] = '추가';
$lang['admin_oauthclients_popup_add_title'] = 'OAuth 클라이언트 추가';
$lang['admin_oauthclients_popup_select_user_title'] = '실제 사용자와 연결';
$lang['admin_oauthclients_error_exists'] = '이미 존재하는 client_id입니다';
$lang['admin_oauthclients_confirm_delete'] = '계속하시겠습니까?';
$lang['admin_oauthclients_tab_sessions'] = '세션';
$lang['admin_oauthclients_tab_sessions_description'] = '활성 REST API OAuth 세션 목록';
$lang['admin_oauthclients_button_purge'] = '모두 삭제';

$lang['admin_settings_title'] = '설정';
