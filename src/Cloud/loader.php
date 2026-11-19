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
	if ( file_exists( $path . '/wp-config.php') ) {
		define ( 'BGAPPS_WPROOT', $path );
		break;
	}
}

require dirname( dirname( __DIR__ ) ) . '/vendor/autoload.php';
require __DIR__ . '/Api.php';
require __DIR__ . '/Auth.php';
require __DIR__ . '/Config.php';

$config = new Config();

session_set_cookie_params( 0, $config->get('cookiePath') );
\Delight\Cookie\Session::start();
