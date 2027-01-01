<?php
/**
 * File: Loader.php
 *
 * @since      1.0.0
 * @package    Cloud
 * @author     BoldGrid <support@boldgrid.com>
 * @link       https://boldgrid.com
 */

namespace Cloud;

/**
 * Class: Loader
 *
 * Load the authentication.
 *
 * @since      1.0.0
 */
class Auth {

    /**
     * Config object.
     * @var \Cloud\Config
     */
    protected $config;

    /**
     * Setup configurations.
     */
    public function __construct() {
        $this->config = new Config();
    }

    /**
     * Authenticate a user.
     *
     * @since 1.0.0
     */
    public function authenticate(bool $launchEntryPoint = false) {
        $signedLaunch = new SignedLaunch($this->config);
        if ($signedLaunch->enabled() || SignedLaunch::hasGrant()) {
            $signedLaunch->redeem($launchEntryPoint);
            return;
        }

        $response = $this->authenticateRemotely();

        if ( ! empty( $response['is_valid'] ) && $response['is_valid']  ){
            $response = ['validated'=> true, 'is_premium' => true];
        }

        if ( ! empty( $response['validated'] ) ) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            $response['cloud_path'] = BGAPPS_WPROOT;
            \Delight\Cookie\Session::set( 'bg_apps_login', $response );
            \Delight\Cookie\Session::set( 'bg_apps_db', self::getDBCredentials() );

            $origin = $this->safeOrigin( ! empty( $_POST['origin'] ) ? $_POST['origin'] : '' );
            \Delight\Cookie\Session::set( 'bg_apps_origin', $origin );

            $redirect = Api::getAppsUrl(
              ! empty( $_POST['path'] ) ? $_POST['path'] : $this->config->get('brand')['authRedirect'] );

            header( 'Location: ' . $redirect );
            exit;
        }

        http_response_code(403);
        exit;
    }

    /**
     * Logout a users sessions.
     *
     * @since 1.0.0
     */
    public function logout() {
        $signedLaunch = new SignedLaunch($this->config);
        if ($signedLaunch->enabled()) {
            Api::clearSession();
            setcookie(SignedLaunch::SESSION_NAME, '', [
                'expires' => time() - 3600,
                'path' => SignedLaunch::ENTRY_PATH,
                'secure' => true,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            header('Cache-Control: no-store');
            header('Location: ' . $this->config->get('brand')['url']);
            exit;
        }

        $origin = $this->safeOrigin( (string) \Delight\Cookie\Session::get( 'bg_apps_origin' ) );

        Api::clearSession();

        header( 'Location: ' . $origin );
        exit;
    }

    /**
     * Get credentials from WP.
     *
     * Note: this cannot run at the same time as adminer, function conflicts.
     *
     * @since 1.0.0
     *
     * @return array Credentials.
     */
    public static function getDBCredentials() {
        require ( BGAPPS_WPROOT . '/wp-config.php' );
        return [
            'DB_HOST' => DB_HOST,
            'DB_NAME' => DB_NAME,
            'DB_USER' => DB_USER,
            'DB_PASSWORD' => DB_PASSWORD,
        ];
    }

    /**
     * Reach out to the boldgrid asset server to authenticate.
     *
     * @since 1.0.0
     *
     * @param  bool $requirePremium Does authentication require a premium subscription.
     * @return boolean              Is this user authenticated?
     */
    protected function authenticateRemotely() {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return ['validated' => false];
        }

        $token = ! empty( $_POST['token'] ) && is_string($_POST['token']) ? $_POST['token'] : null;
        $postedSiteId = ! empty( $_POST['site_id'] ) && is_string($_POST['site_id']) ? $_POST['site_id'] : null;
        $postedConnectKey = ! empty( $_POST['connect_key'] ) && is_string($_POST['connect_key']) ? $_POST['connect_key'] : null;
        $binding = $this->localBinding();

        if ($binding === null || $token === null) {
            return ['validated' => false];
        }
        if (
            ($postedSiteId !== null && !hash_equals($binding['environment_id'], $postedSiteId))
            || ($postedConnectKey !== null && !hash_equals($binding['connect_key'], $postedConnectKey))
        ) {
            return ['validated' => false];
        }

        $endpoint = $this->config->get('brand')['apiServer'] . 'v1/environments/auth';
        return $this->apiCall($endpoint, [
            'X-Central-Environment-Id: ' . $binding['environment_id'],
            'X-Central-Environment-Token: ' . $token,
            'X-Central-Connect-Key: ' . $binding['connect_key'],
        ]);
    }

    /**
     * @return array{environment_id: string, connect_key: string}|null
     */
    protected function localBinding() {
        if (!defined('BGAPPS_WPROOT')) {
            return null;
        }
        $wpLoad = BGAPPS_WPROOT . '/wp-load.php';
        $wpConfig = BGAPPS_WPROOT . '/wp-config.php';
        if (is_readable($wpLoad)) {
            require_once $wpLoad;
        } elseif (is_readable($wpConfig)) {
            require_once $wpConfig;
        }
        if (!function_exists('get_option')) {
            return null;
        }
        $connect = get_option('central_connect', []);
        $environmentId = is_array($connect) ? ($connect['environment_id'] ?? '') : '';
        $connectKey = get_option('boldgrid_api_key', '');
        if (!is_string($environmentId) || $environmentId === '' || !is_string($connectKey) || $connectKey === '') {
            return null;
        }
        return [
            'environment_id' => $environmentId,
            'connect_key' => $connectKey,
        ];
    }

    protected function safeOrigin(string $origin): string {
        $brand = $this->config->get('brand')['url'];
        if ($origin === '') {
            return $brand;
        }
        $brandHost = parse_url($brand, PHP_URL_HOST);
        $originHost = parse_url($origin, PHP_URL_HOST);
        $scheme = parse_url($origin, PHP_URL_SCHEME);
        if (
            is_string($brandHost)
            && is_string($originHost)
            && hash_equals(strtolower($brandHost), strtolower($originHost))
            && in_array($scheme, ['https', 'http'], true)
        ) {
            return $origin;
        }
        return $brand;
    }

    /**
     * Make a remote API Call.
     *
     * @since 1.0.0
     *
     * @param  string $url URL to call.
     * @param  array  $headers Extra request headers.
     * @return array       JSON response.
     */
    protected function apiCall( $url, array $headers = [] ) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_USERAGENT, Api::getAppsUrl() );
        curl_setopt($ch, CURLOPT_URL, $url);
        if ($headers) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }
        $response = curl_exec($ch);

        return json_decode( $response, true );
    }
}
