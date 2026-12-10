<?php
/**
 * Translation file
 * 
 * @license https://opensource.org/licenses/MIT MIT
 * @link https://github.com/jorani/jorani
 * @since         0.1.0
 */

$lang['leaves_summary_title'] = '내 휴가 현황';
$lang['leaves_summary_title_overtime'] = '초과 근무 내역 (보상 휴가로 추가됨)';
$lang['leaves_summary_key_overtime'] = '보상 대상';
$lang['leaves_summary_thead_type'] = '휴가 유형';
$lang['leaves_summary_thead_available'] = '사용 가능';
$lang['leaves_summary_thead_taken'] = '사용';
$lang['leaves_summary_thead_entitled'] = '부여';
$lang['leaves_summary_thead_description'] = '설명';
$lang['leaves_summary_thead_actual'] = '실제';
$lang['leaves_summary_thead_simulated'] = '예상';
$lang['leaves_summary_tbody_empty'] = '이 기간에 부여되거나 사용한 일수가 없습니다. 인사 담당자 또는 매니저에게 문의하십시오.';
$lang['leaves_summary_flash_msg_error'] = '지정된 휴가 규칙이 없습니다. 인사 담당자 또는 매니저에게 문의하십시오.';
$lang['leaves_summary_date_field'] = '보고서 기준일';

$lang['leaves_index_title'] = '내 휴가 신청';
$lang['leaves_index_thead_tip_view'] = '조회';
$lang['leaves_index_thead_tip_edit'] = '수정';
$lang['leaves_index_thead_tip_cancel'] = '취소';
$lang['leaves_index_thead_tip_delete'] = '삭제';
$lang['leaves_index_thead_tip_history'] = '이력 보기';
$lang['leaves_index_thead_id'] = 'ID';
$lang['leaves_index_thead_start_date'] = '시작일';
$lang['leaves_index_thead_end_date'] = '종료일';
$lang['leaves_index_thead_cause'] = '사유';
$lang['leaves_index_thead_duration'] = '기간';
$lang['leaves_index_thead_type'] = '유형';
$lang['leaves_index_thead_status'] = '상태';
$lang['leaves_index_thead_requested_date'] = '신청일';
$lang['leaves_index_thead_last_change'] = '최근 변경';
$lang['leaves_index_button_export'] = '목록 내보내기';
$lang['leaves_index_button_create'] = '새 신청';
$lang['leaves_index_popup_delete_title'] = '휴가 신청 삭제';
$lang['leaves_index_popup_delete_message'] = '휴가 신청 1건을 삭제합니다. 이 작업은 되돌릴 수 없습니다.';
$lang['leaves_index_popup_delete_question'] = '계속하시겠습니까?';
$lang['leaves_index_popup_delete_button_yes'] = '삭제';
$lang['leaves_index_popup_delete_button_no'] = '취소';

$lang['leaves_history_thead_changed_date'] = '변경일';
$lang['leaves_history_thead_change_type'] = '변경 유형';
$lang['leaves_history_thead_changed_by'] = '변경자';
$lang['leaves_history_thead_start_date'] = '시작일';
$lang['leaves_history_thead_end_date'] = '종료일';
$lang['leaves_history_thead_cause'] = '사유';
$lang['leaves_history_thead_duration'] = '기간';
$lang['leaves_history_thead_type'] = '유형';
$lang['leaves_history_thead_status'] = '상태';

$lang['leaves_create_title'] = '휴가 신청';
$lang['leaves_create_field_start'] = '시작일';
$lang['leaves_create_field_end'] = '종료일';
$lang['leaves_create_field_type'] = '휴가 유형';
$lang['leaves_create_field_duration'] = '기간';
$lang['leaves_create_field_duration_message'] = '부여 일수를 초과했습니다.';
$lang['leaves_create_field_overlapping_message'] = '같은 기간에 이미 신청한 휴가가 있습니다.';
$lang['leaves_create_field_cause'] = '사유 (선택)';
$lang['leaves_create_field_status'] = '상태';
$lang['leaves_create_button_create'] = '휴가 신청';
$lang['leaves_create_button_cancel'] = '취소';
$lang['leaves_create_button_submit'] = '신청하기';
$lang['leaves_create_button_draft'] = '임시 저장';
$lang['leaves_create_credit_left'] = '%s일 남음';
$lang['leaves_create_flash_msg_success'] = '휴가 신청이 생성되었습니다.';
$lang['leaves_create_flash_msg_error'] = '휴가 신청이 생성 또는 수정되었지만, 지정된 매니저가 없습니다.';
$lang['leaves_flash_msg_end_before_start'] = '종료일은 시작일과 같거나 그 이후여야 합니다.';

$lang['leaves_flash_spn_list_days_off'] = '기간 내 휴무일 %s일';
$lang['leaves_flash_msg_overlap_dayoff'] = '휴가 신청 기간이 휴무일과 겹칩니다.';

$lang['leaves_edit_html_title'] = '휴가 신청 수정';
$lang['leaves_edit_title'] = '휴가 신청 수정 #';
$lang['leaves_edit_field_start'] = '시작일';
$lang['leaves_edit_field_end'] = '종료일';
$lang['leaves_edit_field_type'] = '휴가 유형';
$lang['leaves_edit_field_duration'] = '기간';
$lang['leaves_edit_field_duration_message'] = '부여 일수를 초과했습니다.';
$lang['leaves_edit_field_cause'] = '사유 (선택)';
$lang['leaves_edit_field_status'] = '상태';
$lang['leaves_edit_button_update'] = '휴가 수정';
$lang['leaves_edit_button_cancel'] = '취소';
$lang['leaves_edit_flash_msg_error'] = '이미 제출된 휴가 신청은 수정할 수 없습니다.';
$lang['leaves_edit_flash_msg_success'] = '휴가 신청이 수정되었습니다.';

$lang['leaves_validate_mandatory_js_msg'] = '"" + fieldname + " 항목은 필수입니다."';
$lang['leaves_validate_flash_msg_no_contract'] = '지정된 휴가 규칙이 없습니다. 인사 담당자 또는 매니저에게 문의하십시오.';
$lang['leaves_validate_flash_msg_overlap_period'] = '두 개의 연간 휴가 기간에 걸친 휴가는 신청할 수 없습니다. 휴가 신청을 두 건으로 나누어 생성하십시오.';

$lang['leaves_cancellation_flash_msg_error'] = '이 휴가 신청은 취소할 수 없습니다.';
$lang['leaves_cancellation_flash_msg_success'] = '취소 요청이 전송되었습니다.';
$lang['requests_cancellation_accept_flash_msg_success'] = '휴가 신청이 취소되었습니다.';
$lang['requests_cancellation_accept_flash_msg_error'] = '취소 요청을 승인하는 중 오류가 발생했습니다.';
$lang['requests_cancellation_reject_flash_msg_success'] = '휴가 신청이 원래 상태인 승인됨으로 되돌아갔습니다.';
$lang['requests_cancellation_reject_flash_msg_error'] = '취소 요청을 반려하는 중 오류가 발생했습니다.';

$lang['leaves_delete_flash_msg_error'] = '이 휴가 신청은 삭제할 수 없습니다.';
$lang['leaves_delete_flash_msg_success'] = '휴가 신청이 삭제되었습니다.';

$lang['leaves_view_title'] = '휴가 신청 조회 #';
$lang['leaves_view_html_title'] = '휴가 신청 조회';
$lang['leaves_view_field_start'] = '시작일';
$lang['leaves_view_field_end'] = '종료일';
$lang['leaves_view_field_type'] = '휴가 유형';
$lang['leaves_view_field_duration'] = '기간';
$lang['leaves_view_field_cause'] = '사유';
$lang['leaves_view_field_status'] = '상태';
$lang['leaves_view_button_edit'] = '수정';
$lang['leaves_view_button_back_list'] = '목록으로';

$lang['leaves_export_title'] = '휴가 목록';
$lang['leaves_export_thead_id'] = 'ID';
$lang['leaves_export_thead_start_date'] = '시작일';
$lang['leaves_export_thead_start_date_type'] = '오전/오후';
$lang['leaves_export_thead_end_date'] = '종료일';
$lang['leaves_export_thead_end_date_type'] = '오전/오후';
$lang['leaves_export_thead_cause'] = '사유';
$lang['leaves_export_thead_duration'] = '기간';
$lang['leaves_export_thead_type'] = '유형';
$lang['leaves_export_thead_status'] = '상태';

$lang['leaves_button_send_reminder'] = '알림 보내기';
$lang['leaves_reminder_flash_msg_success'] = '매니저에게 알림 이메일을 보냈습니다.';

$lang['leaves_comment_title'] = '댓글';
$lang['leaves_comment_new_comment'] = '새 댓글';
$lang['leaves_comment_send_comment'] = '댓글 등록';
$lang['leaves_comment_author_saying'] = ' 님의 댓글';
$lang['leaves_comment_status_changed'] = '휴가 상태 변경: ';
