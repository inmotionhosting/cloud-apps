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

$report = '/var/lib/cloud-apps/goaccess/report.html';
header('Content-Type: text/html; charset=UTF-8');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; base-uri 'none'; form-action 'none'");
header('X-Content-Type-Options: nosniff');
if (is_readable($report)) {
    readfile($report);
}

if ( $renderHeader ) {
    ob_end_flush();
}
