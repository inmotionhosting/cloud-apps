<?php

ini_set( 'display_errors', '0' );

require __DIR__ . '/loader.php';

if ( ! \Cloud\Api::hasAccess( 'premium', 'files' ) ) {
    \Cloud\Api::redirectUnauthenticated();
}

$config = new \Cloud\Config();
$brandConfig = $config->get( 'brand' );

define( 'FM_EMBED', true );
define( 'FM_SHOW_HIDDEN', true );
define( 'FM_DATETIME_FORMAT', 'Y-m-d H:i:s' );

// The flat route sets DOCUMENT_ROOT to the WordPress root and lets Tiny File
// Manager derive its URL. The directory routes use the configured path.
$documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
if ( $signedLaunch->enabled() ) {
    $_SERVER['DOCUMENT_ROOT'] = realpath(BGAPPS_WPROOT);
    define( 'FM_ROOT_PATH', $_SERVER['DOCUMENT_ROOT'] );
    define( 'FM_SELF_URL', \Cloud\SignedLaunch::destination('files') );
} elseif ( $legacyFileManagerRoute ) {
    $_SERVER['DOCUMENT_ROOT'] = BGAPPS_WPROOT;
} else {
    define( 'FM_SELF_URL', $config->get( 'tinyfilemanager' )['path'] );
    if ( $documentRoot === '' || strpos( $documentRoot, '/home/bgdemo' ) !== false || ! file_exists( $documentRoot ) ) {
        $_SERVER['DOCUMENT_ROOT'] = BGAPPS_WPROOT;
    }
}

$renderHeader = ! isset( $_POST['ajax'] );
if ( $renderHeader ) {
    ob_start();
    ?>
    <title><?php echo $brandConfig['title']; ?> | File Management</title>
    <link rel="icon" href="<?php echo $brandConfig['favicon']; ?>" type="image/x-icon">
    <?php
    \Cloud\Api::printHeader();
}

require_once BGAPPS_ROOT . '/src/files/tinyfilemanager.php';

if ( $renderHeader ) {
    ob_end_flush();
}
