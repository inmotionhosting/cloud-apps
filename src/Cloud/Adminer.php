<?php
/**
 * File: Adminer.php
 *
 * @since      1.0.0
 * @package    Cloud
 * @author     BoldGrid <support@boldgrid.com>
 * @link       https://boldgrid.com
 */

use \Delight\Cookie\Session;

/**
 * Class: AdminerSoftware
 *
 * Load the api.
 *
 * @since      1.0.0
 */
class BgAdminer extends \Adminer {

    /**
     * Config object.
     * @var \Cloud\Config
     */
    protected $config;

    public function __construct() {
        $this->config = new \Cloud\Config();

        if (( new \Cloud\SignedLaunch($this->config) )->enabled()) {
            return;
        }

        // Temporary fix for GET authentication failure
        // Force POST
        if (isset( $_REQUEST['server']) && isset( $_REQUEST['bg_connect']) && $_REQUEST['bg_connect'] == "1") {
            header('Location: ' . $_SERVER['SCRIPT_URI']);

            if ( ! in_array( php_sapi_name(), array( 'apache', 'apache2handler' ), true ) ) {
                die();
            }
        }
    }
    /**
     * Get DB credentials from the WP.
     *
     * @since 1.0.0
     *
     * @return array Credentials.
     */
    protected static function getDBCredentials() {
          return [
              'vendor' => 'server',
              'server' => Session::get( 'bg_apps_db' )['DB_HOST'],
              'username' => Session::get( 'bg_apps_db' )['DB_USER'],
              'database' => Session::get( 'bg_apps_db' )['DB_NAME'],
              'password' => Session::get( 'bg_apps_db' )['DB_PASSWORD'],
          ];
    }

    /**
     * Get name of app.
     *
     * @since 1.0.0
     *
     * @return string Name.
     */
    public function name() {
        $databaseConfig = $this->config->get('adminer');
        if ($databaseConfig['showVersion']) {
            $brandConfig = $this->config->get( 'brand' );
            $url = htmlspecialchars( $brandConfig['url'], ENT_QUOTES, 'UTF-8' );
            $name = htmlspecialchars( $brandConfig['name'], ENT_QUOTES, 'UTF-8' );
            return '<a href="' . $url . '"'
                . target_blank() . ' id="h1">Cloud WordPress Apps | ' . $name . '</a>';
        }
    }

    /**
     * Print styles.
     *
     * @since 1.0.0
     */
    public function head() {
        parent::head();
        ?>
        <style>
        body {
            position: relative;
            margin-top: 85px;
        }
        </style>
        <?php
    }

    /**
     * Get application credentials.
     *
     * @since 1.0.0
     *
     * @return array Credentials.
     */
    public function credentials() {
        $database = self::getDBCredentials();
        return [ $database['server'], $database['username'], $database['password'] ];
    }

    /**
     * If this user logged in?
     *
     * @since 1.0.0
     *
     * @return Is Logged in
     */
    public function login( $arg1, $arg2 ) {
        return true;
    }

    /**
     * Try to authenticate.
     *
     * @since 1.0.0
     */
    public function try_login() {
      $database = self::getDBCredentials();
      if ( ! empty( $database['server'] ) && ! empty( $database['username'] ) && ! empty( $database['password'] ) ) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_USERAGENT, \Cloud\Api::getAppsUrl() );
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_URL,
          $_SERVER['REQUEST_SCHEME'] . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ["Cookie: PHPSESSID=" . session_id()]);
        curl_setopt($ch, CURLOPT_POSTFIELDS,
          http_build_query([
            'auth[driver]' => $database['vendor'],
            'auth[server]' => $database['server'],
            'auth[username]' => $database['username'],
            'auth[password]' => $database['password'],
          ]));
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
        $response = curl_exec($ch);
        curl_close($ch);
      }
      else if ( (isset( $_REQUEST['bg_connect'] ) || isset( $_REQUEST['connect'] ) ) && ! isset( $_REQUEST['server']) ) {
            $database = self::getDBCredentials();
            set_password( $database['vendor'], $database['server'], $database['username'], $database['password'] );

            if ( ! empty( $database['server'] ) && ! empty( $database['username'] ) ) {
                redirect( auth_url( $database['vendor'], $database['server'], $database['username'], $database['database'] ) );
            }
        }
    }

    /**
     * Print the login form.
     *
     * If we are requesting the logged in, they are already logged in.
     *
     * @since 1.0.0
     */
    public function loginForm() {
        if (( new \Cloud\SignedLaunch($this->config) )->enabled()) {
            echo '<p>Could not connect to the WordPress database. Check the site database configuration.</p>';
            return;
        }
        $database = self::getDBCredentials();
        $databaseConfig = $this->config->get('adminer');
        if ( ! empty( $database['server'] ) && ! empty( $database['username'] ) || isset( $_REQUEST['server']) ) {
        $this->try_login();
        ?>
          <form method="post" action="<?php echo $databaseConfig['path'] ?>">
              <input type="hidden" name="auth[driver]" value="<?php echo $database['vendor']; ?>">
              <input type="hidden" name="auth[server]" value="<?php echo $database['server']; ?>">
              <input type="hidden" name="auth[username]" value="<?php echo $database['username']; ?>">
              <input type="hidden" name="auth[password]" value="<?php echo $database['password']; ?>">
              <input type="hidden" name="auth[db]" value="<?php echo $database['database']; ?>">
              <p>We could not automatically connect you. Please click below to try again.</p>
              <br>
              <button type="submit" name="bg_connect" value="1">Connect</button>
            </form>
        <?php
        } else {
            // We've lost the session storing the credentials
            // Force reauthentication
            \Cloud\Api::redirectUnauthenticated();
        }
    }

    /**
     * Print before app.
     *
     * @since 1.0.0
     */
    public function headers() {
      ?> <link rel="icon" href="<?php echo $this->config->get('brand')['favicon'] ?>" type="image/x-icon"> <?php
        \Cloud\Api::printHeader( 'database' );
    }

    public function title() {
      ?> <link rel="icon" href="<?php echo $this->config->get('brand')['favicon'] ?>" type="image/x-icon"> <?php
        \Cloud\Api::printHeader( 'database' );
    }
}
