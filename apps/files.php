<?php

ini_set('display_errors',0);

require '../src/Cloud/loader.php';

if ( \Cloud\Api::hasAccess( 'premium' ) ) {
    define( 'FM_EMBED', true );
    define( 'FM_SHOW_HIDDEN', true );
    define( 'FM_DATETIME_FORMAT', 'Y-m-d H:i:s' );

//    if ( ! file_exists( $_SERVER['DOCUMENT_ROOT'] ) ) {
        $_SERVER['DOCUMENT_ROOT'] = BGAPPS_WPROOT;
//    }

if ( ! isset( $_POST['ajax'] ) ) {
    $config = new \Cloud\Config();
    $brandConfig = $config->get('brand');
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
