<?php

use Cloud\Api;
use Cloud\Config;
use Cloud\SignedLaunch;

require_once __DIR__ . '/../../src/Cloud/SignedLaunch.php';

// Called by the VPS reverse proxy, never by Central. Do not initialize a
// session for anonymous traffic or fall back to legacy authentication.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || !SignedLaunch::isHttps()
    || empty($_COOKIE[SignedLaunch::SESSION_NAME]) || SignedLaunch::hasGrant()) {
    SignedLaunch::deny();
}

require __DIR__ . '/../../src/Cloud/loader.php';

if (!(new SignedLaunch(new Config()))->enabled() || !Api::hasAccess('premium', 'goaccess')) {
    SignedLaunch::deny();
}

session_write_close();
http_response_code(204);
