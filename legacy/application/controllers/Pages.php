<?php
/**
 * This controller loads the static and custom pages of the application
 * 
 * @license https://opensource.org/licenses/MIT MIT
 * @since   0.4.0
 */

if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * This class serve default and cutom pages.
 * Please note that a page can be the implementation of a custom report (see Controller Report)
 * @property CI_Config $config
 * @property CI_Lang $lang
 * @property MY_Loader $load
 */
class Pages extends CI_Controller
{

    /**
     * Default constructor
     */
    public function __construct()
    {
        parent::__construct();
        setUserContext($this);
    }

    /**
     * Display a simple view indicating that the business object was not found.
     */
    public function notfound(): void
    {
        $data = getUserContext($this);
        $data['title'] = 'Error';
        $this->output->set_status_header(404);
        $this->load->view('templates/header', $data);
        $this->load->view('menu/index', $data);
        $this->load->view('pages/notfound', $data);
        $this->load->view('templates/footer', $data);
    }

    /**
     * bricksum: what the home screen shows — the person's balance per leave type, their coming
     * leave, the requests waiting for them as a manager, and who is away in the next 14 days.
     * @return array<string, mixed>
     */
    private function homeData(): array
    {
        $this->load->model('leaves_model');
        $userId = (int) $this->user_id;
        $today = date('Y-m-d');
        $to = date('Y-m-d', strtotime('+13 days'));

        $balances = [];
        $summary = $this->leaves_model->getLeaveBalanceForEmployee($userId, $today);
        foreach (($summary ?? []) as $name => $row) {
            $entitled = (float) ($row[1] ?? 0);
            $taken = (float) ($row[0] ?? 0);
            if ($entitled > 0 || $taken > 0) {
                $balances[] = ['name' => (string) $name, 'entitled' => $entitled, 'taken' => $taken, 'left' => $entitled - $taken];
            }
        }
        usort($balances, static fn($a, $b) => $b['entitled'] <=> $a['entitled']);

        $mine = $this->db->select('leaves.id, leaves.startdate, leaves.enddate, leaves.duration, leaves.status, types.name AS type')
            ->from('leaves')->join('types', 'types.id = leaves.type')
            ->where('leaves.employee', $userId)->where('leaves.enddate >=', $today)->where_in('leaves.status', [1, 2, 3])
            ->order_by('leaves.startdate', 'asc')->limit(5)->get()->result_array();

        $waiting = $this->db->select('leaves.id, leaves.startdate, leaves.enddate, leaves.duration, types.name AS type, users.firstname, users.lastname')
            ->from('leaves')->join('types', 'types.id = leaves.type')->join('users', 'users.id = leaves.employee')
            ->where('users.manager', $userId)->where('leaves.status', 2)
            ->order_by('leaves.startdate', 'asc')->limit(5)->get()->result_array();
        $waitingCount = (int) $this->leaves_model->countLeavesRequestedToManager($userId);
        $this->load->model('bxbalance_model');
        $balanceWaiting = $this->bxbalance_model->pendingFor((int) $userId); // carry-over/advance forms to approve

        // Away in the next 14 days: accepted and requested leave of active people, without the leave type
        $people = $this->db->select('id, firstname, lastname')->from('users')->where('active', 1)
            ->order_by('lastname', 'asc')->order_by('firstname', 'asc')->limit(40)->get()->result_array();
        $away = $this->db->select('employee, startdate, enddate, status')->from('leaves')
            ->where('startdate <=', $to)->where('enddate >=', $today)->where_in('status', [2, 3])->get()->result_array();
        $contract = $this->db->select('contract')->from('users')->where('id', $userId)->get()->row();
        $off = [];
        if (!is_null($contract) && !is_null($contract->contract)) {
            $rows = $this->db->select('date, title')->from('dayoffs')->where('contract', (int) $contract->contract)
                ->where('date >=', $today)->where('date <=', $to)->get()->result_array();
            foreach ($rows as $row) {
                $off[$row['date']] = (string) $row['title'];
            }
        }
        return ['bx_today' => $today, 'bx_balances' => $balances, 'bx_mine' => $mine, 'bx_waiting' => $waiting,
            'bx_waiting_count' => $waitingCount, 'bx_balance_waiting' => $balanceWaiting,
            'bx_to_sign' => $this->bxbalance_model->toSignCount((int) $userId), 'bx_people' => $people, 'bx_away' => $away, 'bx_off' => $off];
    }

    /**
     * Display a page with this order of priority (based on the provided page name) :
     *  1. Does the page exist into local/pages/{lang}/ (this allows you to overwrite default pages)?
     *  2. Does the page exist into the views available in views/pages/ folder?
     * Pages are not public and we take into account the language of the connected user.
     * If the page name contains the keyword export, then we don't output the default template.
     * @param string $page Name of the view (and of the corresponding PHP file)
     */
    public function view(string $page = 'home'): void
    {
        $data = getUserContext($this);
        // bricksum: pages under local/pages are custom reports over everyone's leave: HR and administrators only
        if (file_exists(FCPATH . 'local/pages/' . $this->language_code . '/' . $page . '.php')) {
            $this->auth->checkIfOperationIsAllowed('report_list');
        }
        $trans = array("-" => " ", "_" => " ", "." => " ");
        $data['title'] = ucfirst(strtr($page, $trans)); // Capitalize the first letter
        if ($page === 'home' && $this->language_code === 'ko') {
            $data['title'] = '홈';
        }
        //The page containing export in their name are returning another MIMETYPE
        if (strpos($page, 'export') === FALSE) {//Don't include header and menu
            $this->load->view('templates/header', $data);
            $this->load->view('menu/index', $data);
        }
        if ($page === 'home') { // bricksum: the home screen is built from data, in one view for every language
            $this->load->view('pages/home_dashboard', array_merge($data, $this->homeData()));
            $this->load->view('templates/footer', $data);
            return;
        }
        $view = 'pages/' . $this->language_code . '/' . $page . '.php';
        $pathCI = APPPATH . 'views/';
        $pathLocal = FCPATH . 'local/';
        //Check if we have a user-defined view
        if (file_exists($pathLocal . $view)) {
            $this->load->customView($pathLocal, $view, $data);
        } else {//Load the page from the default location (CI views folder)
            if (!file_exists($pathCI . $view)) {
                log_message('error', '{controllers/pages/view} Not found=' . $pathCI . $view);
                redirect('notfound');
            }
            $this->load->view($view, $data);
        }
        if (strpos($page, 'export') === FALSE) {
            $this->load->view('templates/footer', $data);
        }
    }

}
