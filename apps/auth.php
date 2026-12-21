<?php

require __DIR__ . '/../src/Cloud/loader.php';

$authenticator = new \Cloud\Auth();
$action = ! empty( $_REQUEST['action'] ) ? $_REQUEST['action'] : null;

if ( $action === 'logout' && ! \Cloud\SignedLaunch::hasGrant() ) {
    $authenticator->logout();
}

$authenticator->authenticate( $launchEntryPoint ?? false );
