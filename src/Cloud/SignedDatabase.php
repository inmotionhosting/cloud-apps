<?php

namespace Cloud;

final class SignedDatabase {
    // Called only after the database tool guard. Grant redemption does not
    // bootstrap WordPress or start a database connection.
    public static function prepare(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        if (array_key_exists('auth', $_POST)) {
            SignedLaunch::deny();
        }
        if (($method === 'GET' || $method === 'HEAD') && is_string($_GET['file'] ?? null)) {
            // Embedded Adminer assets are served before its database bootstrap.
            return;
        }

        if (!isset($_SESSION['bg_apps_db'])) {
            if ($method !== 'GET') {
                SignedLaunch::deny();
            }
            $_SESSION['bg_apps_db'] = Auth::getDBCredentials();
        }
        $db = $_SESSION['bg_apps_db'];

        if ($method === 'GET' && !isset($_GET['server']) && !isset($_GET['username'])) {
            $target = SignedLaunch::destination('database') . '?' . http_build_query([
                'server' => $db['DB_HOST'],
                'username' => $db['DB_USER'],
                'db' => $db['DB_NAME'],
            ]);
            header('Location: ' . $target, true, 303);
            exit;
        }
        if (($_GET['server'] ?? null) !== $db['DB_HOST'] || ($_GET['username'] ?? null) !== $db['DB_USER']) {
            SignedLaunch::deny();
        }

        // Supply Adminer's normal server-side auth state instead of performing
        // its legacy HTTP self-login or putting credentials into browser forms.
        $_SESSION['pwds'] = ['server' => [$db['DB_HOST'] => [$db['DB_USER'] => $db['DB_PASSWORD']]]];
    }
}
