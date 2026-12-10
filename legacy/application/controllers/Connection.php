<?php
/**
 * This controller manages the connection to the application
 * 
 * @license https://opensource.org/licenses/MIT MIT
 * @since   0.1.0
 */

if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

use League\OAuth2\Client\Provider\Google;
use League\OAuth2\Client\Provider\GenericProvider;
use League\OAuth2\Client\Token\AccessToken;

/**
 * This class manages the connection to the application
 * CodeIgniter uses a cookie to store session's details.
 * @property CI_Config $config
 * @property CI_Lang $lang
 * @property CI_Loader $load
 * @property CI_Input $input
 * @property CI_Output $output
 * @property Contracts_model $contracts_model
 * @property Dayoffs_model $dayoffs_model
 * @property Entitleddays_model $entitleddays_model
 * @property Leaves_model $leaves_model
 * @property OAuthClients_model $oauthclients_model
 * @property Organization_model $organization_model
 * @property Positions_model $positions_model
 * @property Overtime_model $overtime_model
 * @property Types_model $types_model
 * @property Users_model $users_model
 */
class Connection extends CI_Controller
{

    /**
     * Default constructor
     */
    public function __construct()
    {
        parent::__construct();
        $this->load->library('polyglot');
        if ($this->session->userdata('language') == NULL) {
            $availableLanguages = explode(",", $this->config->item('languages'));
            $languageCode = $this->polyglot->language2code($this->config->item('language'));
            if (isset($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
                if (in_array($_SERVER['HTTP_ACCEPT_LANGUAGE'], $availableLanguages)) {
                    $languageCode = $_SERVER['HTTP_ACCEPT_LANGUAGE'];
                }
            }
            $this->session->set_userdata('language_code', $languageCode);
            $this->session->set_userdata('language', $this->polyglot->code2language($languageCode));
        }
        $this->lang->load('session', $this->session->userdata('language'));
        $this->lang->load('global', $this->session->userdata('language'));
    }

    /**
     * Login form
     */
    public function login(): void
    {
        //The login form is not used with SAML2 authentication mode
        $samlEnabled = filter_var($this->config->item('saml_enabled'), FILTER_VALIDATE_BOOLEAN, ['' => FILTER_NULL_ON_FAILURE]);
        if ($samlEnabled === TRUE) {
            redirect('api/sso');
        }
        //If we are already connected (login bookmarked), then redirect to home
        if ($this->session->userdata('logged_in') === TRUE) {
            redirect('home');
        }

        $data['title'] = lang('session_login_title');
        $data['help'] = $this->help->create_help_link('global_link_doc_page_login');
        $this->load->helper('form');
        $this->load->library('form_validation');
        $this->form_validation->set_rules('login', lang('session_login_field_login'), 'required');

        $data['last_page'] = $this->session->userdata('last_page');
        if ($this->form_validation->run() === FALSE) {
            $data['language'] = $this->session->userdata('language');
            $data['language_code'] = $this->session->userdata('language_code');
            $data['flash_partial_view'] = $this->load->view('templates/flash', $data, TRUE);
            $this->load->view('templates/header', $data);
            $this->load->view('session/login', $data);
            $this->load->view('templates/footer');
        } else {
            $this->load->model('users_model');
            //Set language
            $languages = explode(",", $this->config->item('languages'));
            $language = $this->input->get_post('language', true);
            if (in_array($language, $languages)) {
                $this->session->set_userdata('language_code', $language);
                $this->session->set_userdata('language', $this->polyglot->code2language($language));
            } else {
                $this->session->set_userdata('language_code', 'en');
                $this->session->set_userdata('language', $this->polyglot->code2language('en'));
            }

            $password = $this->input->post('password');
            $loggedin = FALSE;
            $ldapEnabled = filter_var($this->config->item('ldap_enabled'), FILTER_VALIDATE_BOOLEAN, ['' => FILTER_NULL_ON_FAILURE]);
            if ($ldapEnabled === TRUE) {
                if ($password != "") { //Bind to MS-AD with blank password might return OK
                    $ldapUri = sprintf('ldap://%s:%d', $this->config->item('ldap_host'), $this->config->item('ldap_port'));
                    $ldap = ldap_connect($ldapUri);
                    ldap_set_option($ldap, LDAP_OPT_PROTOCOL_VERSION, 3);
                    set_error_handler(static function (int $_errno, string $_errstr, string $_errfile, int $_errline): bool {
                        return true; /* ignore errors */
                    });
                    $basedn = "";
                    $ldapSearchUser = filter_var($this->config->item('ldap_search_user'), FILTER_VALIDATE_BOOLEAN, ['' => FILTER_NULL_ON_FAILURE]);
                    if ($ldapSearchUser === TRUE) {
                        $bind = ldap_bind($ldap, $this->config->item('ldap_search_user'), $this->config->item('ldap_search_password'));
                        $resultSet = ldap_search($ldap, $this->config->item('ldap_basedn'), sprintf($this->config->item('ldap_search_pattern'), $this->input->post('login')));
                        $userEntry = ldap_first_entry($ldap, $resultSet);
                        $basedn = ldap_get_dn($ldap, $userEntry);
                    } else {
                        //Priority is given to the base DN defined into the database, then try with the template
                        $basedn = $this->users_model->getBaseDN($this->input->post('login'));
                        if ($basedn == "") {
                            $basedn = sprintf($this->config->item('ldap_basedn'), $this->input->post('login'));
                        }
                    }

                    $bind = ldap_bind($ldap, $basedn, $password);
                    restore_error_handler();
                    if ($bind) {
                        $loggedin = $this->users_model->checkCredentialsLDAP($this->input->post('login'));
                    } else {
                        //Attempt to login the user with the password stored into DB, provided this password is not emptye
                        if ($password != "") {
                            $loggedin = $this->users_model->checkCredentials($this->input->post('login'), $password);
                        }
                    }
                    ldap_close($ldap);
                }
            } else {
                $loggedin = $this->users_model->checkCredentials($this->input->post('login'), $password);
            }

            if ($loggedin == FALSE) {
                log_message('error', '{controllers/session/login} Invalid login id or password for user=' . $this->input->post('login'));
                if ($this->users_model->isActive($this->input->post('login'))) {
                    $this->session->set_flashdata('msg', lang('session_login_flash_bad_credentials'));
                } else {
                    $this->session->set_flashdata('msg', lang('session_login_flash_account_disabled'));
                }
                redirect('session/login');
            } else {
                $this->load->model('sessions_model');
                $this->sessions_model->purgeOldData();
                $this->redirectToLastPage();
            }
        }
    }

    /**
     * Logout the user and destroy the session data
     */
    public function logout(): void
    {
        $this->session->sess_destroy();
        redirect('session/login');
    }

    /**
     * Change the language and redirect to last page (i.e. page that submit the language form)
     */
    public function language(): void
    {
        $this->load->helper('form');

        //Prevent transversal path attack and the selection of an unavailable language
        $languages = explode(",", $this->config->item('languages'));
        $language = $this->input->get_post('language', true);
        if (in_array($language, $languages)) {
            $this->session->set_userdata('language_code', $language);
            $this->session->set_userdata('language', $this->polyglot->code2language($language));
        }
        if ($this->input->post('last_page') == FALSE) {
            $this->redirectToLastPage();
        } else {
            $this->redirectToLastPage($this->input->post('last_page'));
        }
    }

    /**
     * If the user has a target page (e.g. link in an e-mail), redirect to this destination
     * @param string $page Force the redirection to a given page
     */
    private function redirectToLastPage($page = ""): void
    {
        if ($page !== "") {
            redirect(localPath($page));
        } else {
            if ($this->session->userdata('last_page') != '') {
                if (strpos($this->session->userdata('last_page'), 'index.php', strlen($this->session->userdata('last_page')) - strlen('index.php'))) {
                    $this->session->set_userdata('last_page', base_url() . 'home');
                }
                if ($this->session->userdata('last_page_params') == '') {
                    redirect($this->session->userdata('last_page'));
                } else {
                    redirect($this->session->userdata('last_page') . '?' . $this->session->userdata('last_page_params'));
                }
            } else {
                redirect('home');
            }
        }
    }

    /**
     * Try to authenticate the user using one of the OAuth2 providers
     */
    public function loginOAuth2(): void
    {
        $oauth2Enabled = filter_var($this->config->item('oauth2_enabled'), FILTER_VALIDATE_BOOLEAN, ['' => FILTER_NULL_ON_FAILURE]);
        $oauth2Provider = $this->config->item('oauth2_provider');
        $oauth2ClientId = $this->config->item('oauth2_client_id');
        $oauth2ClientSecret = $this->config->item('oauth2_client_secret');
        if ($oauth2Enabled === FALSE) {
            $this->output->set_output('ERROR: OAuth2 is disabled');
            return;
        }
        $authCode = $this->input->post('auth_code');

        if (!is_null($authCode)) {
            $this->load->model('users_model');
            switch (strtolower($oauth2Provider)) {
                case 'google':
                    $provider = new Google([
                        'clientId' => $oauth2ClientId,
                        'clientSecret' => $oauth2ClientSecret,
                        'redirectUri' => 'postmessage',
                        'accessType' => 'offline',
                    ]);
                    /** @var AccessToken $token */
                    $token = $provider->getAccessToken('authorization_code', ['code' => $authCode]);
                    try {
                        /** @var \League\OAuth2\Client\Provider\GoogleUser $ownerDetails */
                        $ownerDetails = $provider->getResourceOwner($token);
                        $email = $ownerDetails->getEmail();
                        //If we find the e-mail address into the database, we're good
                        $loggedin = $this->users_model->checkCredentialsEmail($email);
                        if ($loggedin === TRUE) {
                            $this->output->set_output('OK');
                        } else {
                            $this->output->set_output(lang('session_login_flash_bad_credentials'));
                        }
                    } catch (Exception $e) {
                        $this->output->set_output('ERROR: ' . $e->getMessage());
                    }
                    break;
                default:
                    $this->output->set_output('ERROR: unsupported OAuth2 provider');
                    return;
            }
        } else {
            $this->output->set_output('ERROR: Invalid OAuth2 token');
            return;
        }
    }

    /**
     * bricksum: the OpenID Connect provider (`oauth2_provider` = oidc), or NULL when it is not configured
     */
    private function oidcProvider(): ?GenericProvider
    {
        $enabled = filter_var($this->config->item('oauth2_enabled'), FILTER_VALIDATE_BOOLEAN);
        if (!$enabled || strtolower((string) $this->config->item('oauth2_provider')) !== 'oidc') {
            return NULL;
        }
        return new GenericProvider([
            'clientId' => $this->config->item('oauth2_client_id'),
            'clientSecret' => $this->config->item('oauth2_client_secret'),
            'redirectUri' => base_url() . 'session/oidc/callback',
            'urlAuthorize' => $this->config->item('oauth2_authorize_url'),
            'urlAccessToken' => $this->config->item('oauth2_token_url'),
            'urlResourceOwnerDetails' => $this->config->item('oauth2_userinfo_url'),
            'scopes' => ['openid', 'email', 'profile'],
            'scopeSeparator' => ' ',
            'pkceMethod' => GenericProvider::PKCE_METHOD_S256,
        ]);
    }

    /**
     * bricksum: start an OpenID Connect sign-in (redirect to the issuer)
     */
    public function loginOidc(): void
    {
        $provider = $this->oidcProvider();
        if (is_null($provider)) {
            show_404();
            return;
        }
        $url = $provider->getAuthorizationUrl();
        $this->session->set_userdata('oidc_state', $provider->getState());
        $this->session->set_userdata('oidc_pkce', $provider->getPkceCode());
        redirect($url);
    }

    /**
     * bricksum: end of an OpenID Connect sign-in. Signs in the existing, active user whose
     * e-mail equals the issuer's `email` claim; with `oauth2_auto_create`, a person nobody has a user for is sent to register().
     */
    public function loginOidcCallback(): void
    {
        $provider = $this->oidcProvider();
        if (is_null($provider)) {
            show_404();
            return;
        }
        $state = (string) $this->session->userdata('oidc_state');
        $pkce = (string) $this->session->userdata('oidc_pkce');
        $this->session->unset_userdata('oidc_state');
        $this->session->unset_userdata('oidc_pkce');
        $code = (string) $this->input->get('code');
        $loggedin = FALSE;
        if ($state !== '' && $code !== '' && hash_equals($state, (string) $this->input->get('state'))) {
            try {
                $provider->setPkceCode($pkce);
                /** @var AccessToken $token */
                $token = $provider->getAccessToken('authorization_code', ['code' => $code]);
                $owner = $provider->getResourceOwner($token)->toArray();
                $email = isset($owner['email']) ? (string) $owner['email'] : '';
                if ($email !== '') {
                    $this->load->model('users_model');
                    $loggedin = $this->users_model->checkCredentialsEmail($email);
                    if ($loggedin !== TRUE
                        && filter_var($this->config->item('oauth2_auto_create'), FILTER_VALIDATE_BOOLEAN)
                        && !$this->users_model->emailExists($email)) {
                        // Nobody has this e-mail yet: the person completes their own registration.
                        // The e-mail stays in the server-side session; the form never posts it.
                        $this->session->sess_regenerate(TRUE);
                        $this->session->set_userdata('sso_pending', [
                            'email' => $email,
                            'name' => isset($owner['name']) ? (string) $owner['name'] : '',
                            'time' => time(),
                        ]);
                        redirect('session/register');
                        return;
                    }
                }
            } catch (Exception $e) {
                log_message('error', '{controllers/connection/loginOidcCallback} ' . $e->getMessage());
            }
        }
        if ($loggedin === TRUE) {
            $this->session->sess_regenerate(TRUE);
            redirect('home');
        } else {
            $this->session->set_flashdata('msg', lang('session_login_flash_bad_credentials'));
            redirect('session/login');
        }
    }

    /**
     * bricksum: the registration a person completes after their first SSO sign-in (GET shows the
     * form, POST creates the user). Reachable only with `sso_pending` in the session, which
     * loginOidcCallback sets after the issuer vouched for the e-mail. The person chooses their
     * name, department, position and hiring date; nothing that decides rights.
     */
    public function register(): void
    {
        if (is_null($this->oidcProvider()) || !filter_var($this->config->item('oauth2_auto_create'), FILTER_VALIDATE_BOOLEAN)) {
            show_404();
            return;
        }
        $pending = $this->session->userdata('sso_pending');
        if (!is_array($pending) || empty($pending['email']) || (time() - (int) ($pending['time'] ?? 0)) > 1800) {
            $this->session->unset_userdata('sso_pending');
            redirect('session/login');
            return;
        }
        $email = (string) $pending['email'];
        $this->load->model('users_model');
        if ($this->users_model->emailExists($email)) { // created meanwhile (second tab, or by an administrator)
            $this->session->unset_userdata('sso_pending');
            if ($this->users_model->checkCredentialsEmail($email) === TRUE) {
                redirect('home');
            } else {
                $this->session->set_flashdata('msg', lang('session_login_flash_bad_credentials'));
                redirect('session/login');
            }
            return;
        }

        $this->load->helper('form');
        $this->load->library('form_validation');
        $this->load->model('organization_model');
        $this->load->model('positions_model');
        $this->lang->load('users', $this->session->userdata('language'));
        $entities = $this->organization_model->getAllEntities();
        $positions = $this->positions_model->getPositions();
        $entityIds = implode(',', array_map(static fn($e) => (int) $e->id, $entities));
        $positionIds = implode(',', array_map(static fn($p) => (int) $p['id'], $positions));

        // Names are printed unescaped by upstream views: letters, marks, digits, space, dot and hyphen only.
        $nameRule = 'regex_match[/^[\p{L}\p{M}\p{N} .\-]+$/u]';
        $this->form_validation->set_rules('firstname', lang('users_create_field_firstname'), ['trim', 'required', 'max_length[64]', $nameRule]);
        $this->form_validation->set_rules('lastname', lang('users_create_field_lastname'), ['trim', 'required', 'max_length[64]', $nameRule]);
        $this->form_validation->set_rules('entity', lang('users_create_field_entity'), ['required', 'in_list[' . $entityIds . ']']);
        $this->form_validation->set_rules('position', lang('users_create_field_position'), ['required', 'in_list[' . $positionIds . ']']);
        $this->form_validation->set_rules('datehired', lang('users_create_field_hired'), ['required', 'regex_match[/^\d{4}-\d{2}-\d{2}$/]']);

        $valid = $this->form_validation->run();
        $dateError = FALSE;
        if ($valid === TRUE) {
            $date = (string) $this->input->post('datehired');
            $parts = array_map('intval', explode('-', $date));
            if (!checkdate($parts[1], $parts[2], $parts[0]) || $parts[0] < 1950 || $date > date('Y-m-d', strtotime('+1 year'))) {
                $valid = FALSE;
                $dateError = TRUE;
            }
        }
        if ($valid !== TRUE) {
            $name = trim((string) ($pending['name'] ?? ''));
            $pos = strrpos($name, ' ');
            $data['title'] = lang('session_register_title') ?: 'Complete your registration';
            $data['help'] = '';
            $data['language'] = $this->session->userdata('language');
            $data['language_code'] = $this->session->userdata('language_code');
            $data['email'] = $email;
            $data['default_firstname'] = $pos === FALSE ? $name : substr($name, 0, $pos);
            $data['default_lastname'] = $pos === FALSE ? '' : substr($name, $pos + 1);
            $data['entities'] = $entities;
            $data['positions'] = $positions;
            $data['date_error'] = $dateError;
            $data['flash_partial_view'] = $this->load->view('templates/flash', $data, TRUE);
            $this->load->view('templates/header', $data);
            $this->load->view('session/register', $data);
            $this->load->view('templates/footer');
            return;
        }

        $created = $this->users_model->createFromSso($email, [
            'firstname' => (string) $this->input->post('firstname'),
            'lastname' => (string) $this->input->post('lastname'),
            'organization' => (int) $this->input->post('entity'),
            'position' => (int) $this->input->post('position'),
            'datehired' => (string) $this->input->post('datehired'),
        ], (string) $this->session->userdata('language_code'));
        $this->session->unset_userdata('sso_pending');
        if ($created) {
            log_message('error', '{controllers/connection/register} created a user for ' . $email);
        }
        if ($this->users_model->checkCredentialsEmail($email) === TRUE) {
            redirect('home');
        } else {
            $this->session->set_flashdata('msg', lang('session_login_flash_bad_credentials'));
            redirect('session/login');
        }
    }

    /**
     * bricksum: leave the registration without creating a user
     */
    public function registerCancel(): void
    {
        $this->session->unset_userdata('sso_pending');
        redirect('session/login');
    }

    /**
     * Returns the metadata needed for SAML2 Authentication
     */
    public function metadata(): void
    {
        /** @var array<string, mixed> $samlSettings */
        $samlSettings = []; // From config/saml.php (to avoid PHPStan error)
        require_once APPPATH . 'config/saml.php';
        $settings = new OneLogin\Saml2\Settings($samlSettings, true);
        $metadata = $settings->getSPMetadata();
        $errors = $settings->validateMetadata($metadata);
        if (empty($errors)) {
            $this->output->set_content_type('text/xml');
            $this->output->set_output($metadata);
        } else {
            throw new OneLogin\Saml2\Error(
                'Invalid SP metadata: ' . implode(', ', $errors),
                OneLogin\Saml2\Error::METADATA_SP_INVALID
            );
        }
    }

    /**
     * SAML2 SSO endpoint that starts the login via SSO
     */
    public function sso(): void
    {
        /** @var array<string, mixed> $samlSettings */
        $samlSettings = []; // From config/saml.php (to avoid PHPStan error)
        require_once APPPATH . 'config/saml.php';
        $auth = new OneLogin\Saml2\Auth($samlSettings);
        $auth->login();
    }

    /**
     * SAML2 Logout endpoint that perfom the logout
     * This feature is not supported by all IdP (eg. Google)
     * That why a message might appear to explain that you are not logged from the IdP
     */
    public function slo(): void
    {
        /** @var array<string, mixed> $samlSettings */
        $samlSettings = []; // From config/saml.php (to avoid PHPStan error)
        require_once APPPATH . 'config/saml.php';
        $auth = new OneLogin\Saml2\Auth($samlSettings);
        if ($samlSettings['idp']['singleLogoutService']['url'] === '') {
            $data['title'] = lang('session_login_title');
            $data['language'] = $this->session->userdata('language');
            $data['language_code'] = $this->session->userdata('language_code');
            $this->load->view('templates/header', $data);
            $this->load->view('session/noslo', $data);
            $this->load->view('templates/footer');
        } else {
            $returnTo = null;
            $paramters = [];
            $nameId = null;
            $sessionIndex = null;
            if ($this->session->userdata("samlNameId") !== FALSE) {
                $nameId = $this->session->userdata("samlNameId");
            }
            if ($this->session->userdata("samlSessionIndex") !== FALSE) {
                $sessionIndex = $this->session->userdata("samlSessionIndex");
            }
            $this->session->sess_destroy();
            $auth->logout($returnTo, $paramters, $nameId, $sessionIndex, false);
            redirect('api/sso'); // @phpstan-ignore deadCode.unreachable (False positive)
        }
    }

    /**
     * SAML2 sls endpoint
     */
    public function sls(): void
    {
        /** @var array<string, mixed> $samlSettings */
        $samlSettings = []; // From config/saml.php (to avoid PHPStan error)
        require_once APPPATH . 'config/saml.php';
        $auth = new OneLogin\Saml2\Auth($samlSettings);
        if ($this->session->userdata("LogoutRequestID") !== FALSE) {
            $requestID = $this->session->userdata("LogoutRequestID");
        } else {
            $requestID = null;
        }
        $this->session->sess_destroy();
        $auth->processSLO(false, $requestID, false, null, false);
        redirect('api/sso'); // @phpstan-ignore deadCode.unreachable (False positive)
    }

    /**
     * SAML2 acs endpoint. Called by the IdP to perform the connection
     */
    public function acs(): void
    {
        /** @var array<string, mixed> $samlSettings */
        $samlSettings = []; // From config/saml.php (to avoid PHPStan error)
        require_once APPPATH . 'config/saml.php';
        $auth = new OneLogin\Saml2\Auth($samlSettings);
        if ($this->session->userdata("AuthNRequestID") !== FALSE) {
            $requestID = $this->session->userdata("AuthNRequestID");
        } else {
            $requestID = null;
        }

        $auth->processResponse($requestID);
        $errors = $auth->getErrors();
        if (!empty($errors)) {
            log_message('error', '{controllers/session/acs} SSO Errors=' . implode(', ', $errors));
        }

        $loggedin = FALSE;
        if ($auth->isAuthenticated()) {
            $this->session->set_userdata("samlUserdata", $auth->getAttributes());
            $this->session->set_userdata("samlNameId", $auth->getNameId());
            $this->session->set_userdata("samlSessionIndex", $auth->getSessionIndex());
            $this->session->unset_userdata(array('AuthNRequestID'));

            //If we find the e-mail address into the database, we're good
            $this->load->model('users_model');
            $loggedin = $this->users_model->checkCredentialsEmail($auth->getNameId());
            if ($loggedin === TRUE) {
                $this->load->model('sessions_model');
                $this->sessions_model->purgeOldData();
                $this->redirectToLastPage();
            }

            if ($loggedin === FALSE) {
                $data['title'] = lang('session_login_title');
                $data['help'] = $this->help->create_help_link('global_link_doc_page_login');
                $data['language'] = $this->session->userdata('language');
                $data['language_code'] = $this->session->userdata('language_code');
                $data['message'] = lang('session_login_flash_account_disabled');
                $this->load->view('templates/header', $data);
                $this->load->view('session/failure', $data);
                $this->load->view('templates/footer');
            }
        }
    }

}
