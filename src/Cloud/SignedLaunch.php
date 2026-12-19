<?php

namespace Cloud;

use Central\Connect\Authentication\LaunchGrant;

final class SignedLaunch {
    public const ENTRY_PATH = '/ultrastack/';
    public const SESSION_NAME = 'CentralCloudApps';

    private const GRANT_FIELD = 'central_launch_grant';
    private const MAX_CONFIG_BYTES = 65536;
    private const SESSION_KEY = 'bg_apps_launch';
    private const SESSION_LIFETIME = 1800;
    private const DESTINATIONS = [
        'files' => self::ENTRY_PATH . 'files/',
        'database' => self::ENTRY_PATH . 'database/',
        'goaccess' => self::ENTRY_PATH . 'goaccess/',
    ];

    private $settings;
    private $managedVps;

    public function __construct(Config $config) {
        $this->settings = $config->get('central_launch');
        // Existing managed VPS deployments use this auth path, even before
        // their local trust file is enrolled. Never relay their credentials.
        $authPath = $config->get('brand')['authPath'] ?? '';
        $this->managedVps = is_string($authPath) && rtrim($authPath, '/') === '/ultrastack';
    }

    public function enabled(): bool {
        // Even a malformed (non-null) setting opts out of remote authentication.
        return $this->managedVps || $this->settings !== null;
    }

    public static function hasGrant(): bool {
        return array_key_exists(self::GRANT_FIELD, $_POST)
            || array_key_exists(self::GRANT_FIELD, $_GET)
            || array_key_exists(self::GRANT_FIELD, $_COOKIE);
    }

    public static function isHttps(): bool {
        return in_array($_SERVER['HTTPS'] ?? '', ['on', '1'], true);
    }

    public static function destination(string $scope): string {
        return self::DESTINATIONS[$scope];
    }

    public function redeem(bool $entryPoint): void {
        $grant = $_POST[self::GRANT_FIELD] ?? null;
        $scope = $_POST['scope'] ?? null;
        $path = explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0];
        if (!$entryPoint || $path !== self::ENTRY_PATH || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || array_key_exists(self::GRANT_FIELD, $_GET) || array_key_exists(self::GRANT_FIELD, $_COOKIE)
            || !is_string($grant) || $grant === '' || !is_string($scope) || !isset(self::DESTINATIONS[$scope])
            || !self::hasSignedSession()) {
            self::deny();
        }

        $trust = $this->loadTrust();
        if ($trust === null) {
            self::deny();
        }

        try {
            require_once $trust['verifier'];
            $accepted = LaunchGrant::redeem($grant, $trust['config'], $scope);
        } catch (\Throwable $e) {
            self::deny();
        }
        if ($accepted !== true) {
            self::deny();
        }

        // Never carry forward legacy auth, Adminer credentials, or other tool state.
        $_SESSION = [];
        if (!session_regenerate_id(true)) {
            self::deny();
        }
        $_SESSION[self::SESSION_KEY] = [
            'site' => $trust['site'],
            'scope' => $scope,
            'expires' => time() + self::SESSION_LIFETIME,
        ];

        header('Cache-Control: no-store');
        header('Location: ' . self::destination($scope), true, 303);
        exit;
    }

    public function allows(string $scope): bool {
        $session = $_SESSION[self::SESSION_KEY] ?? null;
        if (!self::hasSignedSession() || !isset(self::DESTINATIONS[$scope]) || !is_array($session)
            || ($session['scope'] ?? null) !== $scope || !is_int($session['expires'] ?? null)
            || $session['expires'] <= time()) {
            return false;
        }

        $trust = $this->loadTrust();
        return $trust !== null && ($session['site'] ?? null) === $trust['site'];
    }

    public static function deny(): void {
        header('Cache-Control: no-store');
        http_response_code(403);
        exit;
    }

    private static function hasSignedSession(): bool {
        return session_status() === PHP_SESSION_ACTIVE && session_name() === self::SESSION_NAME;
    }

    private function loadTrust(): ?array {
        if (!is_array($this->settings) || !defined('BGAPPS_WPROOT')) {
            return null;
        }

        $configPath = self::localFile($this->settings['config_path'] ?? null);
        $verifierPath = self::localFile($this->settings['verifier_path'] ?? null);
        $root = realpath(BGAPPS_WPROOT);
        if ($configPath === null || $verifierPath === null || $root === false) {
            return null;
        }

        $json = @file_get_contents($configPath, false, null, 0, self::MAX_CONFIG_BYTES + 1);
        if ($json === false || strlen($json) > self::MAX_CONFIG_BYTES) {
            return null;
        }
        $config = json_decode($json, false, 8);
        if (!($config instanceof \stdClass) || !(($config->keys ?? null) instanceof \stdClass)
            || !is_int($config->wp_user_id ?? null) || $config->wp_user_id <= 0) {
            return null;
        }

        $config->keys = (array) $config->keys;
        // Bind to the actual WordPress root and trust installation; replacing trust
        // invalidates sessions already issued under the old file.
        return [
            'config' => (array) $config,
            'verifier' => $verifierPath,
            'site' => hash('sha256', serialize([$root, $configPath, $verifierPath, $json])),
        ];
    }

    private static function localFile($path): ?string {
        if (!is_string($path) || $path === '' || $path[0] !== '/' || strpos($path, "\0") !== false) {
            return null;
        }
        $resolved = realpath($path);
        return $resolved !== false && is_file($resolved) && is_readable($resolved) ? $resolved : null;
    }
}
