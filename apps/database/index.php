<?php

ini_set( 'display_errors', '0' );

ob_start();

require __DIR__ . '/../../src/Cloud/loader.php';

/**
 * Use the Cloud Apps adapter when loading the bundled Adminer.
 */
function adminer_object() {
    require BGAPPS_ROOT . '/src/Cloud/Adminer.php';
    return new BgAdminer;
}

if ( ! \Cloud\Api::hasAccess( 'premium', 'database' ) ) {
    \Cloud\Api::redirectUnauthenticated();
}

if ( $signedLaunch->enabled() ) {
    \Cloud\SignedDatabase::prepare();
}

require_once BGAPPS_ROOT . '/src/database/adminer.php';

ob_end_flush();
