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
            $response['cloud_path'] = BGAPPS_WPROOT;
            \Delight\Cookie\Session::set( 'bg_apps_login', $response );
            \Delight\Cookie\Session::set( 'bg_apps_db', self::getDBCredentials() );

            $origin = ! empty( $_REQUEST['origin'] ) ? $_REQUEST['origin'] : '';
            \Delight\Cookie\Session::set( 'bg_apps_origin', $origin );

            $redirect = Api::getAppsUrl(
              ! empty( $_REQUEST['path'] ) ? $_REQUEST['path'] : $this->config->get('brand')['authRedirect'] );

            header( 'Location: ' . $redirect );
            exit;
        } else {
           Api::redirectUnauthenticated();
        }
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

        // Get passed in redirect.
        $origin = \Delight\Cookie\Session::get( 'bg_apps_origin' );

        if ( empty( $origin ) ) {
          $config = new Config();
          $brandConfig = $config->get('brand');
          $origin = $brandConfig['url'];
        }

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
        $env = ! empty( $_POST['origin'] ) ? $_POST['origin'] : null;
        $token = ! empty( $_POST['token'] ) ? $_POST['token'] : null;
        $siteId = ! empty( $_POST['site_id'] ) ? $_POST['site_id'] : null;
        $accountId = ! empty( $_POST['account_id'] ) ? $_POST['account_id'] : null;
        $connectKey = ! empty( $_POST['connect_key'] ) ? $_POST['connect_key'] : null;

        if ($siteId) {
          $queryString = http_build_query( [
              'environment_id' => $siteId,
              'token' => $token,
              'key' => $connectKey,
          ] );

          $endpoint = $this->config->get('brand')['apiServer'] . 'v1/environments/auth';
        } else {
          $queryString = http_build_query( [
              'account_id' => $accountId,
              'token' => $token,
          ] );

          $endpoint = $this->config->get('brand')['apiServer'] . 'v1/cloud-wordpress/access';
        }

        $url = $endpoint . '?' . $queryString;

        if ($env && preg_match('/stage/', $env)) {
            $url = str_replace('api-wpc', 'pdt-wp-api', $url);
        }

        return $this->apiCall( $url );
    }

    /**
     * Make a remote API Call.
     *
     * @since 1.0.0
     *
     * @param  string $url URL to call.
     * @return array       JSON response.
     */
    protected function apiCall( $url ) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_USERAGENT, Api::getAppsUrl() );
        curl_setopt($ch, CURLOPT_URL, $url);
        $response = curl_exec($ch);
        curl_close($ch);

        return json_decode( $response, true );
    }
}
