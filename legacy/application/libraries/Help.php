<?php
/**
 * This library helps us to deal with links to documentation
 * 
 * @license https://opensource.org/licenses/MIT MIT
 * @link    https://github.com/jorani/jorani
 * @since   0.3.0
 */

if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * This class helps to build links to documentation pages
 */
class Help
{

    /**
     * Access to CI framework so as to use other libraries
     * @var type Code Igniter framework
     */
    private $CI;

    /**
     * Default constructor
     * 
     */
    public function __construct()
    {
        $this->CI = &get_instance();
        $this->CI->load->helper('language');
        $this->CI->load->library('session');
        $this->CI->lang->load('global', $this->CI->session->userdata('language'));
    }

    /**
     * Test if a help page is available and returns a help link if so
     * @param string $page name of a page of the application
     * @return string link to Help page or empty string
     * 
     */
    /**
     * bricksum: a short Korean guide for the page, shown in place (a popover) instead of a link to the English
     * documentation on jorani.org, which also left half the pages without any help. The text is kept here, one
     * entry per page key; a key without an entry shows no icon. The popover is wired in templates/footer.php.
     */
    private const BX_GUIDE = [
        'global_link_doc_page_my_summary' => '내 휴가 잔여 일수입니다. 종류별로 부여된 일수, 사용한 일수, 남은 일수가 나옵니다. 기준일을 바꾸면 그 날짜 기준으로 다시 계산합니다.',
        'global_link_doc_page_request_leave' => '휴가를 신청합니다. 종류·시작일·종료일과 오전/오후를 고르면 주말·공휴일을 뺀 일수가 자동 계산됩니다. "신청하기"를 누르면 승인자에게 가고, "임시 저장"은 나만 볼 수 있습니다. 잔여 일수보다 길면 신청할 수 없습니다(연차가 부족하면 "연차 이월·선사용"에서 차년도 선사용을 신청하세요).',
        'global_link_doc_page_leave_requests_list' => '내가 신청한 휴가 목록입니다. 상태(임시 저장·승인 대기·승인됨·반려됨·취소)를 보고, 승인 전 신청은 취소하거나 고칠 수 있습니다. 승인된 휴가를 취소하면 승인자에게 취소 요청이 갑니다.',
        'global_link_doc_page_leave_validation' => '내가 승인할 휴가 신청입니다. 각 행에서 승인 또는 반려합니다. Slack의 Out of Office DM 버튼으로도 처리할 수 있습니다.',
        'global_link_doc_page_collaborators_list' => '나에게 직접 보고하는 팀원 목록입니다. 팀원의 휴가 내역과 잔여 일수로 이동할 수 있습니다.',
        'global_link_doc_page_delegations' => '내가 자리를 비울 때 대신 승인할 사람을 지정합니다. 위임받은 사람은 지정한 기간 동안 내 팀원의 신청을 승인·반려할 수 있습니다(본인 신청은 제외).',
        'global_link_doc_page_leave_balance_report' => '팀원의 휴가 잔여 일수를 한 표로 봅니다. 기준일을 바꾸면 그 날짜 기준으로 계산합니다. 매니저가 아니면 이 목록은 비어 있습니다.',
        'global_link_doc_page_leave_balance_employee' => '선택한 직원의 휴가 잔여 일수입니다. 종류별 부여·사용·남은 일수를 기준일 기준으로 보여줍니다.',
        'global_link_doc_page_calendar_individual' => '내 휴가를 달력으로 봅니다. 색은 상태(승인됨·승인 대기 등)를 나타냅니다.',
        'global_link_doc_page_calendar_yearly' => '1년 전체를 한 화면에 봅니다. 회색은 주말, 주황색은 공휴일, 나머지 색은 휴가 상태입니다.',
        'global_link_doc_page_calendar_workmates' => '같은 매니저 아래 동료들의 휴가를 달력으로 봅니다. 일정이 겹치는지 확인할 때 씁니다.',
        'global_link_doc_page_calendar_collaborators' => '내 팀원들의 휴가를 달력으로 봅니다(매니저용).',
        'global_link_doc_page_calendar_department' => '내 부서 사람들의 휴가를 달력으로 봅니다.',
        'global_link_doc_page_calendar_organization' => '조직(부서)을 골라 그 아래 사람들의 휴가를 달력으로 봅니다. 하위 부서 포함 여부를 고를 수 있습니다.',
        'global_link_doc_page_calendar_tabular' => '한 달을 사람×날짜 표로 봅니다. 누가 언제 쉬는지 한눈에 비교할 때 씁니다.',
        'global_link_doc_page_presence_report' => '선택한 달의 근무일·휴가일 집계입니다. 직원별로 실제 근무한 날과 쉰 날을 봅니다.',
        'global_link_doc_page_leaves_report' => '기간·부서별 휴가 사용 내역 보고서입니다. 엑셀로 내보낼 수 있습니다.',
        'global_link_doc_page_list_employees' => '직원 목록입니다. 이름을 누르면 그 사람의 정보와 작업 메뉴(휴가 내역·잔여·부여 일수·수정 등)가 팝업으로 열립니다.',
        'global_link_doc_page_list_users' => '로그인 계정 목록입니다. 계정 생성·수정·비활성화를 합니다. 퇴사자는 삭제하지 말고 비활성화하세요.',
        'global_link_doc_page_create_user' => '새 계정을 만듭니다. 보통은 직원이 Bricksum SSO로 처음 로그인할 때 자동으로 만들어지므로, 예외적인 경우에만 씁니다. 매니저와 휴가 규칙을 꼭 지정하세요.',
        'global_link_doc_page_entitleddays_employee' => '이 직원에게 부여한 휴가 일수입니다. 종류·기간·일수를 넣어 추가하거나 고칩니다. 이월·차년도 선사용이 승인되면 여기에 자동으로 한 줄씩 생깁니다.',
        'global_link_doc_page_entitleddays_contract' => '이 휴가 규칙을 쓰는 모든 직원에게 공통으로 부여하는 일수입니다. 개인별 일수는 직원별 부여 일수에서 넣습니다.',
        'global_link_doc_page_contracts_list' => '휴가 규칙(계약) 목록입니다. 규칙마다 휴가 기간(예: 1/1~12/31)과 공휴일·주말이 정해집니다.',
        'global_link_doc_page_contracts_calendar' => '이 휴가 규칙의 쉬는 날(주말·공휴일)을 지정합니다. 휴가 일수는 이 날들을 빼고 계산됩니다. 주말 이름은 "토요일"·"일요일"을 유지하세요.',
        'global_link_doc_page_edit_leave_type' => '휴가 종류(연차·병가 등)를 관리합니다. "쉬는 날 차감"을 켜면 그 종류는 주말·공휴일도 일수에 포함됩니다.',
        'global_link_doc_page_hr_organization' => '부서 구조를 관리합니다. 부서를 만들고 사람을 배치하면 부서별 달력과 보고서에 쓰입니다.',
        'global_link_doc_page_positions_list' => '직책 목록입니다. 직원 정보의 직책 칸에서 고를 값을 관리합니다.',
        'global_link_doc_page_create_overtime' => '초과 근무를 신청합니다. 승인되면 보상 휴가로 쓸 수 있습니다.',
        'global_link_doc_page_extra_list' => '내가 신청한 초과 근무 목록입니다.',
        'global_link_doc_page_overtime_list' => '내가 승인할 초과 근무 신청입니다.',
        'global_link_doc_page_settings' => '시스템 설정 진단 화면입니다. 설정값은 서버 환경변수로 관리하므로 여기서는 확인만 합니다.',
        'global_link_doc_page_login' => 'Bricksum SSO 버튼으로 로그인합니다. 처음 로그인하면 이름·부서·직책·입사일을 입력하는 가입 화면이 나옵니다.',
    ];

    public function create_help_link($page)
    {
        $text = self::BX_GUIDE[$page] ?? '';
        if ($text === '') {
            return '';
        }
        return '&nbsp;<button type="button" class="bx-help" data-bx-help data-content="' . html_escape($text) . '"'
            . ' aria-label="이 화면 안내" title="이 화면 안내"><i class="mdi mdi-help-circle-outline mdi-18px"></i></button>';
    }

    public function get_default_help_page($page)
    {
        if (lang('global_link_doc_page_calendar_organization') == "") {
            $defaut['global_link_doc_page_calendar_organization'] = 'https://jorani.org/page-calendar-organization.html';
            $defaut['global_link_doc_page_my_summary'] = 'https://jorani.org/page-my-summary.html';
            $defaut['global_link_doc_page_request_leave'] = 'https://jorani.org/how-to-request-a-leave.html';
            $defaut['global_link_doc_page_edit_leave_type'] = 'https://jorani.org/edit-leave-types.html';
            $defaut['global_link_doc_page_hr_organization'] = 'https://jorani.org/page-describe-organization.html';
            $defaut['global_link_doc_page_reset_password'] = 'https://jorani.org/how-to-change-my-password.html';
            $defaut['global_link_doc_page_leave_validation'] = 'https://jorani.org/page-leave-requests-validation.html';
            $defaut['global_link_doc_page_login'] = 'https://jorani.org/page-login-to-the-application.html';
            $defaut['global_link_doc_page_create_user'] = 'https://jorani.org/page-create-a-new-user.html';
            $defaut['global_link_doc_page_list_users'] = 'https://jorani.org/page-list-of-users.html';
            $defaut['global_link_doc_page_list_employees'] = 'https://jorani.org/page-list-of-employees.html';
            if (array_key_exists($page, $defaut)) {
                return "";
            } else {
                return "https://jorani.org/";
            }
        }
    }

}
