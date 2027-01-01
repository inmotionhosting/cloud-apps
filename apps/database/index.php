<?php

namespace Adminer {
    /**
     * Use the Cloud Apps adapter when loading the bundled Adminer.
     * Adminer 5+ looks up adminer_object() inside the Adminer namespace.
     */
    function adminer_object() {
        require \BGAPPS_ROOT . '/src/Cloud/Adminer.php';
        return new \BgAdminer;
    }
}

namespace {
    function adminer_object() {
        return \Adminer\adminer_object();
    }
}

namespace {

ini_set( 'display_errors', '0' );

ob_start();

require __DIR__ . '/../../src/Cloud/loader.php';

if ( ! \Cloud\Api::hasAccess( 'premium', 'database' ) ) {
    \Cloud\Api::redirectUnauthenticated();
}

if (isset($_GET['sqlite']) || isset($_GET['sqlite2']) || (isset($_POST['auth']['driver']) && $_POST['auth']['driver'] !== 'server')) {
    http_response_code(403);
    exit;
}

$sessionDb = \Delight\Cookie\Session::get('bg_apps_db');
if (isset($_POST['auth']['password'])) {
    $posted = is_string($_POST['auth']['password']) ? $_POST['auth']['password'] : '';
    $expected = is_array($sessionDb) ? (string) ($sessionDb['DB_PASSWORD'] ?? '') : '';
    if ($expected === '' || !hash_equals($expected, $posted)) {
        http_response_code(403);
        exit;
    }
}

if ( $signedLaunch->enabled() ) {
    \Cloud\SignedDatabase::prepare();
}

define('CLOUD_APPS_ADMINER', true);
require_once BGAPPS_ROOT . '/src/database/adminer.php';

ob_end_flush();
}
