<?php

ini_set( 'display_errors', '0' );

require __DIR__ . '/../../src/Cloud/loader.php';

if ( ! \Cloud\Api::hasAccess( 'premium', 'goaccess' ) ) {
    \Cloud\Api::redirectUnauthenticated();
}

$renderHeader = ! isset( $_POST['ajax'] );
if ( $renderHeader ) {
    $config = new \Cloud\Config();
    $brandConfig = $config->get( 'brand' );
    ob_start();
    ?>
    <title><?php echo $brandConfig['title']; ?> | Access Logs</title>
    <link rel="icon" href="<?php echo $brandConfig['favicon']; ?>" type="image/x-icon">
    <?php
    \Cloud\Api::printHeader( 'goaccess' );
}

require_once '/usr/share/nginx/html/goaccess/report.html';

if ( $renderHeader ) {
    ob_end_flush();
}
