<?php

ini_set('display_errors',0);

ob_start();

require '../../src/Cloud/loader.php';

/**
 * Override authentication methods.
 *
 * @since X.X.X
 */
function adminer_object() {
    require BGAPPS_ROOT . '/src/Cloud/Adminer.php';
    return new BgAdminer;
}

if ( \Cloud\Api::hasAccess( 'premium' ) ) {
    require_once BGAPPS_ROOT . '/src/database/adminer.php';
} else {
    \Cloud\Api::redirectUnauthenticated();
}

ob_end_flush();
