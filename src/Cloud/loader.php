<?php

namespace Cloud;

$scriptName = ! empty( $_SERVER['SCRIPT_FILENAME'] ) ? $_SERVER['SCRIPT_FILENAME'] : __FILE__;
define ( 'BGAPPS_ROOT', realpath( __DIR__ . '/../../' ) );

$paths = [
	realpath( dirname( $scriptName ) ),
];

if ( ! empty($_SERVER['DOCUMENT_ROOT'] ) && false === strpos( $_SERVER['DOCUMENT_ROOT'], '/home/bgdemo' ) ) {
    $paths[] = $_SERVER['DOCUMENT_ROOT'];
}

if ( ! empty( $_SERVER['CONTEXT_DOCUMENT_ROOT'] ) ) {
    $paths[] = $_SERVER['CONTEXT_DOCUMENT_ROOT'];
}

foreach( $paths as $path ) {
	if ( is_string($path) && $path !== '' && file_exists( $path . '/wp-config.php') ) {
		define ( 'BGAPPS_WPROOT', $path );
		break;
	}
}

require dirname( dirname( __DIR__ ) ) . '/vendor/autoload.php';
require __DIR__ . '/Api.php';
require __DIR__ . '/Auth.php';
require __DIR__ . '/Config.php';
require_once __DIR__ . '/SignedLaunch.php';
require __DIR__ . '/SignedDatabase.php';

$config = new Config();
$signedLaunch = new SignedLaunch($config);

if ($signedLaunch->enabled()) {
    if (!SignedLaunch::isHttps()) {
        SignedLaunch::deny();
    }

    // Keep signed and legacy state (and WordPress authentication) separate.
    header('Cache-Control: no-store');
    session_name(SignedLaunch::SESSION_NAME);
    if (!session_start([
        'cookie_lifetime' => 0,
        'cookie_path' => SignedLaunch::ENTRY_PATH,
        'cookie_domain' => '',
        'cookie_secure' => true,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_cookies' => true,
        'use_only_cookies' => true,
        'use_strict_mode' => true,
        'use_trans_sid' => false,
    ])) {
        SignedLaunch::deny();
    }
} else {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $config->get('cookiePath'),
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    \Delight\Cookie\Session::start();
}
