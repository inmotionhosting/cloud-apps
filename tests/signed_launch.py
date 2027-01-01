"""Exercise signed launch routing and sessions without a Central API or live database."""

import argparse
import base64
from contextlib import closing, contextmanager
import http.client
from http.cookies import SimpleCookie
import json
import os
from pathlib import Path
import re
import shutil
import socket
import subprocess
import tempfile
import time
import unittest
from urllib.parse import urlencode

ROOT = Path(__file__).resolve().parents[1]
HOST = "127.0.0.1"
ENTRY = "/ultrastack/"
GOACCESS_REPORT_PATH_RE = re.compile(
    r"""(?:\$report\s*=\s*|readfile\s*\(\s*)(['"])([^'"]+)\1"""
)
SCOPES = {
    "files": ["files.php", "files/", "files/index.php", "files/files.php"],
    "database": ["database.php", "database/", "database/index.php"],
    "goaccess": ["goaccess/", "goaccess/index.php"],
}
VERIFIER = None
FIXTURE_VERIFIER = r"""<?php
namespace Central\Connect\Authentication;

final class LaunchGrant {
    public static function redeem(string $grant, array $config, string $scope): bool {
        $parts = explode('.', $grant);
        if (count($parts) !== 2 || $parts[0] !== $scope || !ctype_xdigit($parts[1])) {
            return false;
        }
        return (bool) @mkdir($config['replay_dir'] . '/' . $parts[1]);
    }
}
"""


def b64url(raw):
    return base64.urlsafe_b64encode(raw).rstrip(b"=")


class SignedLaunchTest(unittest.TestCase):
    def setUp(self):
        scratch = tempfile.TemporaryDirectory()
        self.addCleanup(scratch.cleanup)
        self.scratch = Path(scratch.name)
        self.app = self.scratch / "cloud-apps"
        shutil.copytree(ROOT / "apps", self.app / "apps")
        shutil.copytree(ROOT / "src", self.app / "src", ignore=shutil.ignore_patterns("local.php"))
        (self.app / "vendor").symlink_to(ROOT / "vendor", target_is_directory=True)
        self.sessions = self.scratch / "sessions"
        self.sessions.mkdir(mode=0o700)
        self.replay = self.scratch / "replay"
        self.replay.mkdir(mode=0o700)
        self.trust_json = self.scratch / "trust.json"
        self.verifier = VERIFIER or self.scratch / "verifier.php"
        if VERIFIER is None:
            self.verifier.write_text(FIXTURE_VERIFIER)
            public = "fixture-only"
        else:
            self.private_key = self.scratch / "test-key.pem"
            subprocess.run(
                ["openssl", "genpkey", "-algorithm", "RSA", "-out", self.private_key],
                capture_output=True, check=True,
            )
            public = subprocess.check_output(
                ["openssl", "pkey", "-in", self.private_key, "-pubout"], text=True
            )
        self.trust = {
            "issuer": "test-issuer",
            "audience": "https://example.test",
            "environment_id": "test-site",
            "account_id": "test-account",
            "keys": {"test-key": public},
            "replay_dir": str(self.replay),
            "wp_user_id": 1,
        }
        self.trust_json.write_text(json.dumps(self.trust))
        self.settings = {
            "config_path": str(self.trust_json),
            "verifier_path": str(self.verifier),
        }
        self.https_fixture = self.scratch / "https.php"
        self.https_fixture.write_text("<?php $_SERVER['HTTPS'] = 'on';\n")
        self.configure(self.settings)
        self.wp_loaded = self.scratch / "wp-loaded"
        self.site = self.make_site("site")

        # Substitute only the server-generated data source in the temporary
        # test fixture. The Cloud Apps report handler and its guard still run.
        report = self.scratch / "report.html"
        report.write_text("<p>Test GoAccess report</p>")
        goaccess = self.app / "apps/goaccess/index.php"
        source = goaccess.read_text()
        match = GOACCESS_REPORT_PATH_RE.search(source)
        self.assertIsNotNone(match, "GoAccess handler must name the report file path")
        goaccess.write_text(source.replace(match.group(2), str(report), 1))

    def configure(self, settings, managed=False):
        # env=development is deliberately present and must never grant access.
        value = base64.b64encode(json.dumps(settings).encode()).decode()
        brand = (
            "'brand' => ['authPath' => '/ultrastack/', 'url' => 'https://portal.example.test/'], "
            if managed else ""
        )
        (self.app / "src/Cloud/config/local.php").write_text(
            "<?php return ['env' => 'development', 'cookiePath' => '/ultrastack/', "
            f"{brand}'central_launch' => "
            f"json_decode(base64_decode('{value}'), true)];\n"
        )

    def make_site(self, name):
        site = self.scratch / name
        site.mkdir()
        (site / "ultrastack").symlink_to(self.app / "apps", target_is_directory=True)
        (site / "wp-config.php").write_text(
            "<?php\n"
            f"file_put_contents('{self.wp_loaded}', 'WordPress loaded');\n"
            "define('DB_HOST', 'localhost:/nonexistent-cloud-apps-test.sock');\n"
            "define('DB_NAME', 'dummy_db');\n"
            "define('DB_USER', 'dummy_user');\n"
            "define('DB_PASSWORD', 'dummy_password');\n"
            "if (!function_exists('get_option')) {\n"
            "    function get_option($name, $default = false) {\n"
            "        $options = [\n"
            "            'boldgrid_api_key' => 'key',\n"
            "            'central_connect' => ['environment_id' => 'site'],\n"
            "        ];\n"
            "        return array_key_exists($name, $options) ? $options[$name] : $default;\n"
            "    }\n"
            "}\n"
        )
        (site / "wp-load.php").write_text(
            "<?php\nrequire_once __DIR__ . '/wp-config.php';\n"
        )
        return site

    @contextmanager
    def server(self, site=None, router=None, https=True):
        with socket.socket() as sock:
            sock.bind((HOST, 0))
            port = sock.getsockname()[1]
        # A regression into the legacy API or HTTP self-login cannot succeed.
        # No fixture supplies a network-capable PHP verifier.
        options = ["-d", f"auto_prepend_file={self.https_fixture}"] if https else []
        with subprocess.Popen(
            ["php", "-d", "allow_url_fopen=0", "-d",
             "disable_functions=curl_init,curl_exec,fsockopen,pfsockopen,stream_socket_client",
             "-d", f"session.save_path={self.sessions}"] + options
            + ["-S", f"{HOST}:{port}", "-t", str(site or self.site)] + ([str(router)] if router else []),
            cwd=self.scratch,
            env={**os.environ, "HOME": str(self.scratch), "CONTEXT_DOCUMENT_ROOT": str(site or self.site)},
            stderr=subprocess.DEVNULL,
        ) as process:
            try:
                deadline = time.monotonic() + 5
                while process.poll() is None and time.monotonic() < deadline:
                    try:
                        with socket.create_connection((HOST, port), timeout=0.1):
                            break
                    except OSError:
                        time.sleep(0.05)
                else:
                    self.fail("PHP test server didn't start")
                yield port
            finally:
                process.terminate()

    def grant(self, scope, **claims):
        if VERIFIER is None:
            return scope + "." + os.urandom(16).hex()
        now = int(time.time())
        payload = {
            "iss": self.trust["issuer"],
            "aud": self.trust["audience"],
            "environment_id": self.trust["environment_id"],
            "sub": self.trust["account_id"],
            "scope": scope,
            "iat": now,
            "exp": now + 60,
            "jti": b64url(os.urandom(32)).decode(),
            **claims,
        }
        header = {"alg": "RS256", "typ": "central-launch+jwt", "kid": "test-key"}
        message = b".".join(b64url(json.dumps(part).encode()) for part in (header, payload))
        signature = subprocess.check_output(
            ["openssl", "dgst", "-sha256", "-sign", self.private_key], input=message
        )
        return (message + b"." + b64url(signature)).decode()

    def request(self, port, path, body=None, cookie=None):
        with closing(http.client.HTTPConnection(HOST, port, timeout=5)) as conn:
            headers = {}
            if cookie:
                headers["Cookie"] = cookie
            if body is not None:
                headers["Content-Type"] = "application/x-www-form-urlencoded"
            conn.request("GET" if body is None else "POST", path,
                         None if body is None else urlencode(body), headers)
            response = conn.getresponse()
            return response.status, response.headers, response.read()

    def launch(self, port, scope, grant=None, cookie=None):
        return self.request(port, ENTRY, {
            "central_launch_grant": grant or self.grant(scope),
            "scope": scope,
            "path": "https://wrong.test/",
            "origin": "https://wrong.test/",
            "redirect": "https://wrong.test/",
            "token": "legacy-token",
            "action": "logout",  # Grant handling takes precedence.
        }, cookie)

    def assert_deny(self, response):
        self.assertEqual(response[0], 403)
        self.assertIsNone(response[1].get("Location"))

    def session_cookie(self, headers):
        cookies = SimpleCookie()
        for value in headers.get_all("Set-Cookie", []):
            cookies.load(value)
        session = cookies["CentralCloudApps"]
        self.assertEqual(session["path"], ENTRY)
        self.assertTrue(session["secure"])
        self.assertTrue(session["httponly"])
        self.assertEqual(session["samesite"], "Lax")
        return f"{session.key}={session.value}", self.sessions / f"sess_{session.value}"

    def test_scoped_files_session_replay_expiry_and_logout(self):
        with self.server() as port:
            anon = self.request(port, ENTRY + "files.php")
            self.assert_deny(anon)
            old_cookie, old_session = self.session_cookie(anon[1])
            grant = self.grant("files")
            self.assert_deny(self.launch(port, "database", grant, old_cookie))
            status, headers, _ = self.launch(port, "files", grant, old_cookie)
            self.assertEqual((status, headers["Location"]), (303, ENTRY + "files/"))
            cookie, session_file = self.session_cookie(headers)
            self.assertNotEqual(cookie, old_cookie)
            self.assertFalse(old_session.exists())
            self.assert_deny(self.launch(port, "files", grant))
            before = re.search(rb's:7:"expires";i:(\d+);', session_file.read_bytes())
            self.assertIsNotNone(before)
            self.assertIn(int(before[1]) - int(time.time()), range(1790, 1801))

            for scope, paths in SCOPES.items():
                for path in paths:
                    result = self.request(port, ENTRY + path, cookie=cookie)
                    if scope == "files":
                        self.assertEqual(result[0], 200, path)
                        self.assertIn(b"bg-nav app-files", result[2])
                        self.assertNotIn(b"auth[password]", result[2])
                        self.assertNotIn(b"Database</button>", result[2])
                    else:
                        self.assert_deny(result)
            self.assertFalse(self.wp_loaded.exists())
            self.assertNotIn(b"bg_apps_db", session_file.read_bytes())
            self.assertIn(before[0], session_file.read_bytes())

            with self.server(self.make_site("other-site")) as other_port:
                self.assert_deny(self.request(other_port, ENTRY + "files/", cookie=cookie))
            session_file.write_bytes(session_file.read_bytes().replace(before[0], b's:7:"expires";i:1;'))
            self.assert_deny(self.request(port, ENTRY + "files/", cookie=cookie))

            status, headers, _ = self.launch(port, "files", cookie=cookie)
            self.assertEqual(status, 303)
            cookie, _ = self.session_cookie(headers)
            status, headers, _ = self.request(port, ENTRY + "?action=logout&origin=https://wrong.test/", cookie=cookie)
            self.assertEqual((status, headers["Location"]),
                             (302, "https://www.boldgrid.com/central/cloud-wordpress"))
            self.assert_deny(self.request(port, ENTRY + "files/", cookie=cookie))

    def test_database_and_goaccess_do_not_share_credentials(self):
        with self.server() as port:
            status, headers, _ = self.launch(port, "database")
            self.assertEqual((status, headers["Location"]), (303, ENTRY + "database/"))
            cookie, session_file = self.session_cookie(headers)
            self.assertFalse(self.wp_loaded.exists())
            for path in SCOPES["database"]:
                status, _, _ = self.request(port, ENTRY + path + "?file=favicon.ico", cookie=cookie)
                self.assertEqual(status, 200, path)
            self.assertFalse(self.wp_loaded.exists())
            status, headers, _ = self.request(port, ENTRY + "database/", cookie=cookie)
            self.assertEqual(status, 303)
            db_url = headers["Location"]
            self.assertTrue(db_url.startswith(ENTRY + "database/?server=localhost"))
            self.assertNotIn("dummy_password", db_url)
            self.assertTrue(self.wp_loaded.exists())
            self.assertIn(b"bg_apps_db", session_file.read_bytes())
            self.assert_deny(self.request(port, db_url, {"auth[driver]": "server"}, cookie))
            status, _, output = self.request(port, db_url, cookie=cookie)
            self.assertEqual(status, 403)  # Only the local, nonexistent MySQL socket is tried.
            self.assertIn(b"Could not connect to the WordPress database", output)
            self.assertNotIn(b"dummy_password", output)
            self.assert_deny(self.request(port, ENTRY + "goaccess/", cookie=cookie))

            status, headers, _ = self.launch(port, "goaccess", cookie=cookie)
            self.assertEqual((status, headers["Location"]), (303, ENTRY + "goaccess/"))
            cookie, session_file = self.session_cookie(headers)
            for path in SCOPES["goaccess"]:
                status, headers, output = self.request(port, ENTRY + path, cookie=cookie)
                self.assertEqual(status, 200)
                self.assertIn(b"Test GoAccess report", output)
                self.assertIn(b"bg-nav app-goaccess", output)
                self.assertNotIn(b"auth[password]", output)
                csp = headers.get("Content-Security-Policy") or ""
                self.assertTrue(csp, "GoAccess must send a Content-Security-Policy")
                self.assertIn("default-src", csp)
            self.assertNotIn(b"bg_apps_db", session_file.read_bytes())
            self.assertNotIn(b"dummy_password", session_file.read_bytes())
            self.assert_deny(self.request(port, ENTRY + "database.php", cookie=cookie))
            self.assert_deny(self.request(port, ENTRY + "files/files.php", cookie=cookie))

    def test_invalid_requests_never_fall_back_to_legacy(self):
        legacy = {"token": "legacy-token", "site_id": "test-site", "connect_key": "test-key"}
        with self.server(https=False) as port:
            self.assert_deny(self.launch(port, "files"))
        with self.server() as port:
            self.assert_deny(self.request(port, ENTRY, legacy))
            for scope in ("wp-admin", "../files", "Files", ""):
                self.assert_deny(self.launch(port, scope))
            grant = self.grant("files")
            self.assert_deny(self.request(port, ENTRY + "?" + urlencode({"central_launch_grant": grant})))
            for path in ("auth.php", "index.php", "files.php", "goaccess/index.php"):
                self.assert_deny(self.request(port, ENTRY + path, {
                    "central_launch_grant": grant, "scope": "files",
                }))
            self.assert_deny(self.request(port, ENTRY, {"central_launch_grant[]": grant, "scope": "files"}))
            self.assert_deny(self.request(port, ENTRY, {"central_launch_grant": grant, "scope[]": "files"}))
            self.assert_deny(self.launch(port, "files", "invalid"))
            for setting in (False, "", [], {"config_path": "https://wrong.test/", "verifier_path": str(self.verifier)},
                            {**self.settings, "verifier_path": str(self.scratch / "missing.php")}):
                self.configure(setting)
                self.assert_deny(self.request(port, ENTRY, legacy))
                self.assert_deny(self.launch(port, "files", grant))
            self.configure(self.settings)
            self.trust_json.write_text("invalid json")
            self.assert_deny(self.launch(port, "files", grant))

            self.configure(None)
            self.assert_deny(self.request(port, ENTRY, {**legacy, "central_launch_grant": ""}))
            self.assert_deny(self.launch(port, "files", grant))
            status, headers, _ = self.request(port, ENTRY + "files.php")
            self.assertEqual((status, headers["Location"]), (302, "https://cloudwp.dev"))
            self.assertFalse(self.wp_loaded.exists())

    def test_goaccess_socket_checks_only_the_existing_signed_session(self):
        auth = ENTRY + "goaccess/socket-auth.php"
        with self.server() as port:
            anonymous = self.request(port, auth)
            self.assert_deny(anonymous)
            self.assertIsNone(anonymous[1].get("Set-Cookie"))
            _, headers, _ = self.launch(port, "files")
            files_cookie, _ = self.session_cookie(headers)
            self.assert_deny(self.request(port, auth, cookie=files_cookie))
            _, headers, _ = self.launch(port, "goaccess", cookie=files_cookie)
            cookie, session_file = self.session_cookie(headers)
            status, headers, body = self.request(port, auth, cookie=cookie)
            self.assertEqual((status, body), (204, b""))
            self.assertIn("no-store", headers["Cache-Control"])
            self.assert_deny(self.request(port, auth, {}, cookie))
            self.assert_deny(self.request(port, auth + "?central_launch_grant=invalid", cookie=cookie))
            with self.server(https=False) as http_port:
                self.assert_deny(self.request(http_port, auth, cookie=cookie))
            self.configure(None)
            self.assert_deny(self.request(port, auth, cookie=cookie))
            self.configure(self.settings)
            session_file.write_bytes(re.sub(rb's:7:"expires";i:\d+;', b's:7:"expires";i:1;', session_file.read_bytes()))
            self.assert_deny(self.request(port, auth, cookie=cookie))
            self.assertFalse(self.wp_loaded.exists())

    def test_real_verifier_checks_site_and_expiry(self):
        if VERIFIER is None:
            self.skipTest("pass --verifier to run actual signed-grant checks")
        with self.server() as port:
            self.assert_deny(self.launch(port, "files", self.grant("files", environment_id="wrong-site")))
            now = int(time.time()) - 120
            self.assert_deny(self.launch(port, "files", self.grant("files", iat=now, exp=now + 60)))

    def test_unenrolled_managed_vps_does_not_attempt_remote_validation(self):
        self.configure(None, managed=True)
        router = self.scratch / "no-relay.php"
        router.write_text(r"""<?php
namespace Cloud;
function curl_init() { throw new \RuntimeException('Unexpected network request'); }
return false;
""")
        with self.server(router=router) as port:
            for path in (ENTRY, ENTRY + "auth.php"):
                self.assert_deny(self.request(port, path, {
                    "token": "token", "site_id": "site", "connect_key": "key",
                }))
            self.assert_deny(self.launch(port, "files"))
            self.assertFalse(self.wp_loaded.exists())

    def test_legacy_remote_result_still_grants_premium_session(self):
        self.configure(None)
        router = self.scratch / "legacy-router.php"
        # Namespaced cURL double for this fixture only. PHP's actual cURL
        # execution is disabled, including if this mock stops intercepting it.
        router.write_text(r"""<?php
namespace Cloud;
function curl_init() { return new \stdClass(); }
function curl_setopt($ch, $option, $value) {
    if ($option === CURLOPT_URL) {
        $ch->url = $value;
    }
    if ($option === CURLOPT_HTTPHEADER) {
        $ch->headers = $value;
    }
}
function curl_exec($ch) {
    $headers = isset($ch->headers) && is_array($ch->headers) ? $ch->headers : [];
    $token = '';
    foreach ($headers as $header) {
        if (stripos($header, 'X-Central-Environment-Token:') === 0) {
            $token = trim(substr($header, strlen('X-Central-Environment-Token:')));
        }
    }
    switch ($ch->url) {
        case 'https://api.boldgrid.com/v1/environments/auth':
            return $token === 'token' ? '{"is_valid":true}' : '{"is_valid":false}';
        default:
            return '{"validated":false}';
    }
}
function curl_close($ch) {}
return false;
""")
        with self.server(router=router, https=False) as port:
            status, headers, _ = self.request(port, ENTRY + "auth.php", {
                "token": "token", "path": "files.php", "origin": "https://portal.example.test/",
                "site_id": "site", "connect_key": "key",
            })
            self.assertEqual((status, headers["Location"]),
                             (302, f"http://{HOST}:{port}{ENTRY}files.php"))
            cookie = headers["Set-Cookie"].split(";", 1)[0]
            status, _, page = self.request(port, ENTRY + "files.php", cookie=cookie)
            self.assertEqual(status, 200)
            self.assertIn(b"bg-nav app-files", page)
            self.assertNotIn(b"dummy_password", page)
            status, headers, _ = self.request(port, ENTRY + "auth.php?action=logout", cookie=cookie)
            self.assertEqual((status, headers["Location"]), (302, "https://www.boldgrid.com/central/cloud-wordpress"))

            self.assert_deny(self.request(port, ENTRY + "auth.php", {
                "token": "token", "path": "files.php", "origin": "https://portal.example.test/",
                "site_id": "site", "connect_key": "other-key",
            }))

            self.assert_deny(self.request(port, ENTRY + "auth.php", {"token": "bad-token"}))


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--verifier", type=Path, help="Path to the installed Central Connect LaunchGrant.php")
    args, unittest_args = parser.parse_known_args()
    if not (ROOT / "vendor/autoload.php").is_file():
        parser.error("run composer install first")
    if args.verifier:
        VERIFIER = args.verifier.resolve(strict=True)
    unittest.main(argv=[__file__, *unittest_args])
