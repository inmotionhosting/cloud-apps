<?php

ini_set('display_errors',0);

require realpath( __DIR__ . '/../../src/Cloud/loader.php' );

$config = new \Cloud\Config();
$brandConfig = $config->get('brand');
$filesConfig = $config->get('tinyfilemanager');

if ( \Cloud\Api::hasAccess( 'premium' ) ) {
    define( 'FM_EMBED', true );
    define( 'FM_SHOW_HIDDEN', true );
    define( 'FM_DATETIME_FORMAT', 'Y-m-d H:i:s' );
    define( 'FM_SELF_URL', $filesConfig['path'] );

    if ( empty( $_SERVER['DOCUMENT_ROOT'] ) || false !== strpos( $_SERVER['DOCUMENT_ROOT'], '/home/bgdemo' ) || ! file_exists( $_SERVER['DOCUMENT_ROOT'] ) ) {
        $_SERVER['DOCUMENT_ROOT'] = BGAPPS_WPROOT;
    }

    if ( ! isset( $_POST['ajax'] ) ) {
        ob_start();
        ?>
        <title><?php echo $brandConfig['title']; ?> | File Management</title>
        <link rel="icon" href="<?php echo $brandConfig['favicon']; ?>" type="image/x-icon">
        <?php
        \Cloud\Api::printHeader();
    }

    require_once BGAPPS_ROOT . '/src/files/tinyfilemanager.php';

    ob_end_flush();
} else {
    \Cloud\Api::redirectUnauthenticated();
}
