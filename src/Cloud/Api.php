<?php
/**
 * File: Api.php
 *
 * @since      1.0.0
 * @package    Cloud
 * @author     BoldGrid <support@boldgrid.com>
 * @link       https://boldgrid.com
 */

namespace Cloud;

use \Delight\Cookie\Session;

/**
 * Class: Api
 *
 * Load the api.
 *
 * @since      1.0.0
 */
class Api {

    /**
     * Print the boldgrid apps navbar.
     *
     * @since 1.0.0
     *
     * @param  string $appName App Name.
     */
    public static function printHeader( $appName = 'files' ) {
        $config = new Config();
        $brandConfig = $config->get('brand');
        $headerImage = $brandConfig['images']['navLogo'];
        $signed = ( new SignedLaunch($config) )->enabled();
        $filesConfig = $config->get('tinyfilemanager');
        $databaseConfig = $config->get('adminer');
        if ($brandConfig['authPath'] === '/ultrastack') {
            $goaccessConfig = $config->get('goaccess');
        }
        ?>
        <link href="https://fonts.googleapis.com/icon?family=Material+Icons|Exo+2" rel="stylesheet">
        <link rel="stylesheet" href="<?php echo $brandConfig['stylesheet'] ?>?<?php echo date('Ymd'); ?>">
        <div class="bg-nav app-<?php echo $appName ?>">
            <span class="bg-nav__title">
            <a href="<?php echo $brandConfig['url']; ?>"><img class="bg-nav__logo" src="<?php echo $headerImage['src'] ?>"></a>
            <span class="bg-nav__tagline"><?php echo $brandConfig['tagline']; ?></span>
            </span>
            <div class="bg-nav--links">
            <?php if (!$signed) { ?>
            <a class="<?php echo 'files' === $appName ? 'selected' : '' ?>" href="<?php echo $filesConfig['path'] ?>"><i class="material-icons">folder</i> <?php echo $filesConfig['menuName'] ?></a>
               <?php if (isset($_SESSION['pwds']['server'][Session::get( 'bg_apps_db' )['DB_HOST']][Session::get( 'bg_apps_db' )['DB_USER']])) { ?>
                <form method="get" action="<?php echo $databaseConfig['path']; ?>">
                  <input type="hidden" name="server" value="<?php echo Session::get( 'bg_apps_db' )['DB_HOST']; ?>">
                   <input type="hidden" name="username" value="<?php echo Session::get( 'bg_apps_db' )['DB_USER']; ?>">
                   <input type="hidden" name="db" value="<?php echo Session::get( 'bg_apps_db' )['DB_NAME']; ?>">
               <?php } else { ?>
                <form method="post" action="<?php echo $databaseConfig['path'] ?>">
                   <input type="hidden" name="auth[driver]" value="server">
                   <input type="hidden" name="auth[server]" value="<?php echo Session::get( 'bg_apps_db' )['DB_HOST']; ?>">
                   <input type="hidden" name="auth[username]" value="<?php echo Session::get( 'bg_apps_db' )['DB_USER']; ?>">
                   <input type="hidden" name="auth[password]" value="<?php echo Session::get( 'bg_apps_db' )['DB_PASSWORD']; ?>">
                   <input type="hidden" name="auth[db]" value="<?php echo Session::get( 'bg_apps_db' )['DB_NAME']; ?>">
                <?php } ?>
                   <button type="submit" class="<?php echo 'database' === $appName ? 'selected' : '' ?>">
                       <i class="material-icons">pie_chart</i> <?php echo $databaseConfig['menuName'] ?>
                   </button>
               </form>
               <?php if ($brandConfig['authPath'] === '/ultrastack') { ?>
                <a class="<?php echo 'goaccess' === $appName ? 'selected' : '' ?>" href="<?php echo $goaccessConfig['path'] ?>"><i class="material-icons">query_stats</i> <?php echo $goaccessConfig['menuName'] ?></a>
                <?php } ?>
            <?php } ?>
               <a href="<?php echo $signed ? SignedLaunch::ENTRY_PATH : $brandConfig['authPath'] ?>?action=logout"><i class="material-icons">person</i> Log Out</a>
            </div>
        </div>
        <?php
    }

    /**
     * Get URL to the apps dir.
     *
     * @since 1.0.0
     *
     * @param  string $script Script name to append.
     * @return string         The path.
     */
    public static function getAppsUrl( $script = '' ) {
        $currentName = ! empty( $_SERVER['SCRIPT_NAME'] ) ? dirname( $_SERVER['SCRIPT_NAME'] ) : null;
        return self::getBaseUrl() . $currentName . '/' . $script;
    }

    /**
     * Get host URL.
     *
     * @since 1.0.0
     *
     * @return string URL.
     */
    public static function getBaseUrl() {
		$httpsEnabled = ! empty( $_SERVER['HTTPS'] ) && 'on' === $_SERVER['HTTPS'];
        $protocol = stripos($_SERVER['SERVER_PROTOCOL'],'https') === true || $httpsEnabled ? 'https://' : 'http://';
        return $protocol . $_SERVER['HTTP_HOST'];
    }

    /**
     * When a user is unauthenticated, redirect to inactive page.
     *
     * @since 1.0.0
     */
    public static function redirectUnauthenticated() {
        $config = new Config();
        if (( new SignedLaunch($config) )->enabled() || SignedLaunch::hasGrant()) {
            SignedLaunch::deny();
        }
        $brandConfig = $config->get('brand');
        self::clearSession();
        header( 'Location: ' . $brandConfig['authDeny'] );
        exit;
    }

    /**
     * Clear session data.
     *
     * @since 1.0.0
     */
    public static function clearSession() {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    /**
     * Does a user have access to an app.
     *
     * @since 1.0.0
     *
     * @param  string  $licenseType Legacy session license.
     * @param  ?string $scope Tool required by the entry point, never from the request.
     * @return boolean              [description]
     */
    public static function hasAccess( $licenseType = 'basic', ?string $scope = null ) {
        $signedLaunch = new SignedLaunch(new Config());
        if (SignedLaunch::hasGrant()) {
            return false;
        }
        if ($signedLaunch->enabled()) {
            return $scope !== null && $signedLaunch->allows($scope);
        }

        $appsLogin = Session::get( 'bg_apps_login' );
        $session = ! empty( $appsLogin ) ? $appsLogin : [];

        $valid = ! empty( $session['validated'] );
        if ( $licenseType !== 'basic' ) {
            $valid = ! empty( $session['is_premium'] );
        }

        if ( !defined('BGAPPS_WPROOT') || ($session['cloud_path'] ?? null) !== BGAPPS_WPROOT ) {
            $valid = false;
        }

        return $valid;
    }
}
