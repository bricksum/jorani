<?php
/**
 * Customized controller for REST API
 * 
 * @license    http://opensource.org/licenses/MIT MIT
 * @since     0.4.3
 */

/**
 * This class specializes the CodeIgniter controller by adding
 * Everything needed for a REST API
 * CORS is supported (preflight requests, verbs, etc.).
 */
/**
 * bricksum: OAuth client secrets are stored as bcrypt of their SHA-256, never in clear, so the database, its
 * backups and the admin page do not hold a usable secret (bcrypt reads 72 bytes; the SHA-256 hex keeps any
 * secret length whole). A secret saved before this change is compared in clear once and replaced by its
 * hash on that first successful use.
 */
function bx_client_secret_hash(string $secret): string
{
    return password_hash(hash('sha256', $secret), PASSWORD_BCRYPT);
}

function bx_client_secret_is_hash(?string $stored): bool
{
    return is_string($stored) && str_starts_with($stored, '$2y$');
}

function bx_client_secret_check(string $secret, ?string $stored): bool
{
    if (bx_client_secret_is_hash($stored)) {
        return password_verify(hash('sha256', $secret), $stored);
    }
    return is_string($stored) && $stored !== '' && hash_equals($stored, $secret);
}

class MY_RestController extends CI_Controller
{

    /**
     * OAuth2 server used by all methods in order to determine if the user is connected
     * @var OAuth2\Server Authentication server 
     */
    protected $server;

    /**
     * Is the API enabled or not
     * @var bool
     */
    protected $isApiEnabled = false;

    /**
     * Default constructor
     * Check user credentials
     */
    public function __construct()
    {
        parent::__construct();
        $this->isApiEnabled = filter_var($this->config->item('api_enabled'), FILTER_VALIDATE_BOOLEAN, ['' => FILTER_NULL_ON_FAILURE]);
        header("Access-Control-Allow-Origin: {$this->config->item('api_access_control_allow_origin')}");
        header("Access-Control-Allow-Methods: {$this->config->item('api_access_control_allow_methods')}");
        header("Access-Control-Allow-Headers: {$this->config->item('api_access_control_allow_headers')}");
        header("Access-Control-Max-Age: {$this->config->item('api_access_control_max_age')}");

        if (!$this->isApiEnabled) {
            $this->output->set_status_header(503, 'Service Unavailable');
            die();
        }

        OAuth2\Autoloader::register();
        // bricksum: the stock storage compares client_secret in clear; this one checks the stored hash.
        $storage = new class ($this->db->conn_id) extends OAuth2\Storage\Pdo {
            public function checkClientCredentials($client_id, $client_secret = null)
            {
                $client = $this->getClientDetails($client_id);
                if (!$client) {
                    return false;
                }
                $stored = $client['client_secret'] ?? null;
                if ($stored === null || $stored === '') { // a public client, as upstream: no secret matches no secret
                    return $client_secret === null || $client_secret === '';
                }
                if ($client_secret === null || !bx_client_secret_check((string) $client_secret, $stored)) {
                    return false;
                }
                if (!bx_client_secret_is_hash($stored)) {
                    $stmt = $this->db->prepare(sprintf('UPDATE %s SET client_secret = :secret WHERE client_id = :client_id', $this->config['client_table']));
                    $stmt->execute(['secret' => bx_client_secret_hash((string) $client_secret), 'client_id' => $client_id]);
                }
                return true;
            }
        };
        $this->server = new OAuth2\Server($storage);
        $this->server->addGrantType(new OAuth2\GrantType\ClientCredentials($storage));
        $this->server->addGrantType(new OAuth2\GrantType\AuthorizationCode($storage));
    }

    /**
     * Check if the input string contains a date
     *
     * @param string $date Date tobe validated
     * @param string $format Optional Date format, 'Y-m-d' by default
     * @return boolean TRUE if the string is a date,false otherwise
     */
    protected function validateDate(string $date, string $format = 'Y-m-d'): bool
    {
        $d = DateTime::createFromFormat($format, $date);
        return $d && $d->format($format) === $date;
    }
}
