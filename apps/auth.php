<?php

require __DIR__ . '/../src/Cloud/loader.php';

$authenticator = new \Cloud\Auth();
$action = ! empty( $_REQUEST['action'] ) ? $_REQUEST['action'] : null;

switch( $action ) {
    case 'logout':
        $authenticator->logout();
        break;
    default:
        $authenticator->authenticate();
        break;
}
