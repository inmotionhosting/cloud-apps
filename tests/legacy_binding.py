"""Pin legacy Cloud Apps auth, origin, GoAccess, and Adminer binding checks."""

from contextlib import closing, contextmanager
import http.client
from http.cookies import SimpleCookie
import os
from pathlib import Path
import re
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
import unittest
from urllib.parse import urlencode, urlparse

ROOT = Path(__file__).resolve().parents[1]
HOST = "127.0.0.1"
ENTRY = "/ultrastack/"
LOCAL_SITE_ID = "local-site"
LOCAL_CONNECT_KEY = "local-connect-key"
# Dummy fixture value for generated wp-config.php. WordPress stores this
# define in clear text; the leak checks only need a distinctive marker.
DB_FIXTURE_VALUE = "fixture-db-marker-not-for-html"
# Current Adminer as of 2026-12-31 is 6.3.4; 4.8.1 is the vendored leftover.
MIN_ADMINER_VERSION = (6, 3, 4)
ADMINER_VERSION_RE = re.compile(r"@version\s+(\d+\.\d+\.\d+)")
GOACCESS_REPORT_PATH_RE = re.compile(
    r"""(?:\$report\s*=\s*|readfile\s*\(\s*)(['"])([^'"]+)\1"""
)
PUBLIC_WEB_ROOTS = (
    "/usr/share/nginx/html",
    "/usr/share/nginx",
    "/var/www/html",
    "/var/www",
    "/usr/local/nginx/html",
    "/usr/local/apache2/htdocs",
    "/usr/share/apache2/default-site",
    str(ROOT / "apps"),
)
API_SERVER = "https://api-wpc.example.test/"
BRAND = {
    "code": "imh",
    "name": "BoldGrid",
    "title": "Cloud WordPress Apps | BoldGrid",
    "tagline": "Cloud Wordpress Premium",
    "stylesheet": "./assets/css/style.css",
    "url": "https://www.boldgrid.com/central/cloud-wordpress",
    "favicon": "assets/img/favicon.ico",
    "authPath": "auth.php",
    "authRedirect": "files.php",
    "authDeny": "https://cloudwp.dev",
    "apiServer": API_SERVER,
    "images": {"navLogo": {"src": "./assets/img/header-logo.png"}},
}


def php_export(value):
    if isinstance(value, dict):
        inner = ", ".join(
            f"{php_export(key)} => {php_export(item)}" for key, item in value.items()
        )
        return f"[{inner}]"
    if isinstance(value, bool):
        return "true" if value else "false"
    if value is None:
        return "null"
    if isinstance(value, (int, float)):
        return str(value)
    escaped = str(value).replace("\\", "\\\\").replace("'", "\\'")
    return f"'{escaped}'"


def parse_version(value):
    parts = value.split(".")
    if len(parts) != 3 or not all(part.isdigit() for part in parts):
        raise ValueError(f"expected a dotted Adminer version, got {value!r}")
    return tuple(int(part) for part in parts)


def vendored_adminer_source():
    return (ROOT / "src/database/adminer.php").read_text(errors="replace")


def vendored_adminer_version():
    match = ADMINER_VERSION_RE.search(vendored_adminer_source())
    if not match:
        raise AssertionError("vendored Adminer must report an @version")
    return match.group(1)


def goaccess_handler_source():
    return (ROOT / "apps/goaccess/index.php").read_text()


def goaccess_report_paths(source=None):
    source = goaccess_handler_source() if source is None else source
    return [match.group(2) for match in GOACCESS_REPORT_PATH_RE.finditer(source)]


def configured_goaccess_report_path(source=None):
    paths = goaccess_report_paths(source)
    if not paths:
        raise AssertionError("GoAccess handler must name the report file path")
    return paths[0]


def path_is_under_public_web_root(path):
    if not path or not os.path.isabs(path):
        return True
    resolved = os.path.normpath(path)
    public_roots = [os.path.normpath(root) for root in PUBLIC_WEB_ROOTS]
    public_roots.append(os.path.normpath(str((ROOT / "apps").resolve())))
    for root in public_roots:
        if resolved == root or resolved.startswith(root + os.sep):
            return True
    lowered = resolved.replace("\\", "/").lower()
    return any(
        marker in lowered
        for marker in ("/nginx/html/", "/www/html/", "/htdocs/", "/public_html/")
    ) or lowered.endswith(("/nginx/html", "/www/html", "/htdocs", "/public_html"))


def substitute_goaccess_report_path(handler, fixture_report):
    source = handler.read_text()
    report_path = configured_goaccess_report_path(source)
    handler.write_text(source.replace(report_path, str(fixture_report), 1))


class LegacyBindingTest(unittest.TestCase):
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
        self.curl_log = self.scratch / "curl.log"
        self.curl_log.write_text("")
        self.report = self.scratch / "report.html"
        self.report.write_text(
            "<p>plain-goaccess-report</p>\n"
            "<?php echo 'GOACCESS_PHP_EXECUTED'; ?>\n"
        )
        substitute_goaccess_report_path(self.app / "apps/goaccess/index.php", self.report)
        self.sqlite_db = self.scratch / "probe.sqlite"
        with sqlite3.connect(self.sqlite_db) as db:
            db.execute("CREATE TABLE cloud_apps_sqlite_probe (id INTEGER)")
            db.commit()
        self.write_local_config()
        self.site = self.make_site("site")
        self.router = self.scratch / "legacy-router.php"
        self.router.write_text(r"""<?php
namespace Cloud;
function curl_init() { return new \stdClass(); }
function curl_setopt($ch, $option, $value) {
    if ($option === CURLOPT_URL) {
        $ch->url = $value;
    }
}
function curl_exec($ch) {
    $log = getenv('CLOUD_APPS_CURL_LOG');
    if (is_string($log) && $log !== '') {
        file_put_contents($log, $ch->url . "\n", FILE_APPEND);
    }
    if (strpos($ch->url, '/v1/environments/auth') !== false) {
        return '{"is_valid":true}';
    }
    if (strpos($ch->url, '/v1/cloud-wordpress/access') !== false) {
        return '{"validated":true,"is_premium":true}';
    }
    return '{"validated":false}';
}
function curl_close($ch) {}
return false;
""")

    def write_local_config(self):
        (self.app / "src/Cloud/config/local.php").write_text(
            "<?php return [\n"
            "    'env' => 'development',\n"
            "    'cookiePath' => '/ultrastack/',\n"
            "    'central_launch' => null,\n"
            f"    'brand' => {php_export(BRAND)},\n"
            "];\n"
        )

    def make_site(self, name):
        site = self.scratch / name
        site.mkdir()
        (site / "ultrastack").symlink_to(self.app / "apps", target_is_directory=True)
        options = {
            "boldgrid_api_key": LOCAL_CONNECT_KEY,
            "central_connect": {"environment_id": LOCAL_SITE_ID},
        }
        options_php = php_export(options)
        (site / "wp-config.php").write_text(
            "<?php\n"
            "define('DB_HOST', 'localhost:/nonexistent-cloud-apps-test.sock');\n"
            "define('DB_NAME', 'dummy_db');\n"
            "define('DB_USER', 'dummy_user');\n"
            f"define('DB_PASSWORD', '{DB_FIXTURE_VALUE}');\n"
            "define('ABSPATH', __DIR__ . '/');\n"
            "$table_prefix = 'wp_';\n"
            "if (!function_exists('get_option')) {\n"
            "    function get_option($name, $default = false) {\n"
            f"        $options = {options_php};\n"
            "        return array_key_exists($name, $options) ? $options[$name] : $default;\n"
            "    }\n"
            "}\n"
        )
        (site / "wp-load.php").write_text(
            "<?php\nrequire_once __DIR__ . '/wp-config.php';\n"
        )
        plugin = site / "wp-content/plugins/central-connect/src/Option"
        plugin.mkdir(parents=True)
        (plugin / "Group.php").write_text(
            "<?php\n"
            "namespace Central\\Connect\\Option;\n"
            "abstract class Group {\n"
            "    const OPTION_NAMESPACE = 'central_connect';\n"
            "    public static function get($key, $default = null) {\n"
            "        $option = get_option(static::OPTION_NAMESPACE, array());\n"
            "        return !empty($option[$key]) ? $option[$key] : $default;\n"
            "    }\n"
            "}\n"
        )
        (plugin / "Connect.php").write_text(
            "<?php\n"
            "namespace Central\\Connect\\Option;\n"
            "class Connect extends Group {\n"
            "    const OPTION_NAMESPACE = 'central_connect';\n"
            "}\n"
        )
        return site

    @contextmanager
    def server(self):
        with socket.socket() as sock:
            sock.bind((HOST, 0))
            port = sock.getsockname()[1]
        env = {
            **os.environ,
            "HOME": str(self.scratch),
            "CONTEXT_DOCUMENT_ROOT": str(self.site),
            "CLOUD_APPS_CURL_LOG": str(self.curl_log),
        }
        with subprocess.Popen(
            ["php", "-d", f"session.save_path={self.sessions}",
             "-S", f"{HOST}:{port}", "-t", str(self.site), str(self.router)],
            cwd=self.scratch,
            env=env,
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

    def request(self, port, path, body=None, cookie=None):
        with closing(http.client.HTTPConnection(HOST, port, timeout=5)) as conn:
            headers = {}
            if cookie:
                headers["Cookie"] = cookie
            if body is not None:
                headers["Content-Type"] = "application/x-www-form-urlencoded"
            conn.request(
                "GET" if body is None else "POST",
                path,
                None if body is None else urlencode(body, doseq=True),
                headers,
            )
            response = conn.getresponse()
            return response.status, response.headers, response.read()

    def session_cookie(self, headers):
        cookies = SimpleCookie()
        raw = headers.get("Set-Cookie")
        self.assertTrue(raw, "expected a session cookie")
        cookies.load(raw)
        morsel = next(iter(cookies.values()))
        return f"{morsel.key}={morsel.value}"

    def login(self, port, **overrides):
        body = {
            "token": "token",
            "path": "files.php",
            "origin": "https://portal.example.test/",
            "site_id": LOCAL_SITE_ID,
            "connect_key": LOCAL_CONNECT_KEY,
            **overrides,
        }
        return self.request(port, ENTRY + "auth.php", body)

    def assert_denied(self, response):
        status, headers, _ = response
        self.assertIn(status, (401, 403), f"expected 401 or 403, got HTTP {status}")
        location = headers.get("Location")
        if location:
            self.assertNotIn("files.php", location)

    def recorded_urls(self):
        return [line for line in self.curl_log.read_text().splitlines() if line]

    def test_matching_local_binding_still_authenticates(self):
        with self.server() as port:
            status, headers, _ = self.login(port)
            self.assertEqual(status, 302)
            self.assertTrue(headers["Location"].endswith(ENTRY + "files.php"))
            cookie = self.session_cookie(headers)
            status, _, page = self.request(port, ENTRY + "files.php", cookie=cookie)
            self.assertEqual(status, 200)
            self.assertIn(b"bg-nav app-files", page)

    def test_mismatched_site_id_is_rejected_even_when_central_is_valid(self):
        with self.server() as port:
            response = self.login(port, site_id="other-site")
            self.assert_denied(response)
            cookie = None
            if response[1].get("Set-Cookie"):
                cookie = response[1].get("Set-Cookie").split(";", 1)[0]
            files = self.request(port, ENTRY + "files.php", cookie=cookie)
            self.assertNotEqual(files[0], 200)

    def test_mismatched_connect_key_is_rejected_even_when_central_is_valid(self):
        with self.server() as port:
            response = self.login(port, connect_key="other-connect-key")
            self.assert_denied(response)
            files = self.request(port, ENTRY + "files.php")
            self.assertNotEqual(files[0], 200)

    def test_origin_stage_does_not_change_central_api_host(self):
        with self.server() as port:
            self.login(port, origin="stage")
            urls = self.recorded_urls()
            self.assertTrue(urls, "expected a Central auth request")
            for url in urls:
                host = urlparse(url).hostname
                self.assertEqual(host, "api-wpc.example.test", url)
                self.assertNotIn("pdt-wp-api", url)

    def test_origin_cannot_open_redirect_on_logout(self):
        evil = "https://evil.example.test/phish"
        with self.server() as port:
            status, headers, _ = self.login(port, origin=evil)
            self.assertEqual(status, 302)
            cookie = self.session_cookie(headers)
            status, headers, _ = self.request(
                port, ENTRY + "auth.php?action=logout", cookie=cookie
            )
            self.assertEqual(status, 302)
            location = headers.get("Location", "")
            self.assertNotEqual(location, evil)
            self.assertNotIn("evil.example.test", location)

    def test_query_string_tokens_do_not_authenticate(self):
        query = urlencode({
            "token": "token",
            "path": "files.php",
            "origin": "https://portal.example.test/",
            "site_id": LOCAL_SITE_ID,
            "connect_key": LOCAL_CONNECT_KEY,
        })
        with self.server() as port:
            status, headers, _ = self.request(
                port, ENTRY + "auth.php?" + query, body={}
            )
            location = headers.get("Location") or ""
            self.assertFalse(
                status == 302 and location.endswith(ENTRY + "files.php"),
                "query-string tokens must not authenticate",
            )
            cookie = None
            if headers.get("Set-Cookie"):
                cookie = headers.get("Set-Cookie").split(";", 1)[0]
            files = self.request(port, ENTRY + "files.php", cookie=cookie)
            self.assertNotEqual(files[0], 200)

    def test_post_login_does_not_require_tokens_on_the_query_string(self):
        with self.server() as port:
            status, headers, _ = self.login(port)
            self.assertEqual(status, 302)
            self.assertTrue(headers["Location"].endswith(ENTRY + "files.php"))

    def test_central_auth_request_does_not_put_tokens_on_the_query_string(self):
        with self.server() as port:
            status, _, _ = self.login(port)
            self.assertEqual(status, 302)
            urls = self.recorded_urls()
            self.assertTrue(urls, "expected a Central auth request")
            for url in urls:
                parsed = urlparse(url)
                self.assertNotIn("token=", parsed.query)
                self.assertNotIn("key=", parsed.query)
                self.assertNotIn("token", parsed.query)
                self.assertNotIn(LOCAL_CONNECT_KEY, url)

    def test_login_session_cookie_is_httponly_secure_samesite(self):
        with self.server() as port:
            status, headers, _ = self.login(port)
            self.assertEqual(status, 302)
            cookies = SimpleCookie()
            raw_values = headers.get_all("Set-Cookie") or []
            self.assertTrue(raw_values, "expected a session cookie")
            for raw in raw_values:
                cookies.load(raw)
            morsel = next(iter(cookies.values()))
            self.assertTrue(morsel["httponly"], "session cookie must be HttpOnly")
            self.assertTrue(morsel["secure"], "session cookie must be Secure")
            self.assertTrue(morsel["samesite"], "session cookie must set SameSite")
            self.assertIn(morsel["samesite"].lower(), ("lax", "strict", "none"))

    def test_session_id_is_regenerated_on_login(self):
        with self.server() as port:
            status, headers, _ = self.request(port, ENTRY + "files.php")
            self.assertIn(status, (302, 401, 403))
            self.assertTrue(headers.get("Set-Cookie"), "expected a pre-login session cookie")
            before = self.session_cookie(headers)
            status, headers, _ = self.request(
                port,
                ENTRY + "auth.php",
                {
                    "token": "token",
                    "path": "files.php",
                    "origin": "https://portal.example.test/",
                    "site_id": LOCAL_SITE_ID,
                    "connect_key": LOCAL_CONNECT_KEY,
                },
                cookie=before,
            )
            self.assertEqual(status, 302)
            after = None
            if headers.get("Set-Cookie"):
                after = self.session_cookie(headers)
                self.assertNotEqual(before, after)
            stale = self.request(port, ENTRY + "files.php", cookie=before)
            self.assertNotEqual(
                stale[0],
                200,
                "pre-login session id must not remain valid after login",
            )
            if after:
                fresh = self.request(port, ENTRY + "files.php", cookie=after)
                self.assertEqual(fresh[0], 200)

    def test_direct_access_to_adminer_php_is_blocked(self):
        with socket.socket() as sock:
            sock.bind((HOST, 0))
            port = sock.getsockname()[1]
        env = {
            **os.environ,
            "HOME": str(self.scratch),
            "CONTEXT_DOCUMENT_ROOT": str(self.site),
            "CLOUD_APPS_CURL_LOG": str(self.curl_log),
        }
        with subprocess.Popen(
            ["php", "-d", f"session.save_path={self.sessions}",
             "-S", f"{HOST}:{port}", "-t", str(self.app)],
            cwd=self.scratch,
            env=env,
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
                status, _, body = self.request(port, "/src/database/adminer.php")
                self.assertIn(status, (401, 403, 404))
                self.assertFalse(b"Adminer" in body)
                self.assertFalse(DB_FIXTURE_VALUE.encode() in body)
            finally:
                process.terminate()

    def test_vendored_adminer_is_a_current_release(self):
        source = vendored_adminer_source()
        version = vendored_adminer_version()
        self.assertNotEqual(
            version,
            "4.8.1",
            "vendored Adminer still reports version 4.8.1",
        )
        self.assertNotIn(
            "version=4.8.1",
            source,
            "vendored Adminer still serves 4.8.1 asset versions",
        )
        self.assertGreaterEqual(
            parse_version(version),
            MIN_ADMINER_VERSION,
            f"vendored Adminer {version} is older than current release "
            f"{'.'.join(str(part) for part in MIN_ADMINER_VERSION)}",
        )

    def test_goaccess_source_reads_report_without_including_it(self):
        source = goaccess_handler_source()
        self.assertNotRegex(
            source,
            r"(?:require|include)(?:_once)?\s*\(?\s*['\"].*report\.html",
        )
        self.assertRegex(
            source,
            r"\breadfile\s*\(",
            "GoAccess must serve the report with readfile()",
        )

    def test_goaccess_report_path_is_outside_public_web_root(self):
        source = goaccess_handler_source()
        paths = goaccess_report_paths(source)
        self.assertTrue(paths, "GoAccess handler must name the report file path")
        self.assertNotIn(
            "/usr/share/nginx/html/goaccess/report.html",
            source,
            "GoAccess still reads the report from the nginx html web root",
        )
        for path in paths:
            self.assertFalse(
                path_is_under_public_web_root(path),
                f"GoAccess report path {path!r} is under a publicly served web root",
            )

    def test_goaccess_does_not_execute_php_in_the_report(self):
        with self.server() as port:
            status, headers, _ = self.login(port)
            self.assertEqual(status, 302)
            cookie = self.session_cookie(headers)
            status, _, output = self.request(port, ENTRY + "goaccess/", cookie=cookie)
            self.assertEqual(status, 200)
            self.assertIn(b"plain-goaccess-report", output)
            self.assertIn(b"<?php echo 'GOACCESS_PHP_EXECUTED'; ?>", output)

    def test_goaccess_serves_report_with_csp_through_cloud_apps(self):
        with self.server() as port:
            status, headers, _ = self.login(port)
            self.assertEqual(status, 302)
            cookie = self.session_cookie(headers)
            status, headers, output = self.request(
                port, ENTRY + "goaccess/", cookie=cookie
            )
            self.assertEqual(status, 200)
            self.assertIn(b"plain-goaccess-report", output)
            self.assertIn(b"bg-nav app-goaccess", output)
            csp = headers.get("Content-Security-Policy") or ""
            self.assertTrue(csp, "GoAccess must send a Content-Security-Policy")
            self.assertIn("default-src", csp)
            self.assertEqual(headers.get("X-Content-Type-Options"), "nosniff")

    def test_adminer_html_does_not_echo_the_database_password(self):
        with self.server() as port:
            status, headers, _ = self.login(port)
            self.assertEqual(status, 302)
            cookie = self.session_cookie(headers)
            status, headers, output = self.request(
                port, ENTRY + "database.php", cookie=cookie
            )
            self.assertFalse(
                DB_FIXTURE_VALUE.encode() in output,
                "Adminer HTML echoed the WordPress database password",
            )
            location = headers.get("Location")
            if location:
                parsed = urlparse(location)
                path = parsed.path if parsed.path.startswith("/") else ENTRY + parsed.path
                if parsed.query:
                    path += "?" + parsed.query
                _, _, followed = self.request(port, path, cookie=cookie)
                self.assertFalse(
                    DB_FIXTURE_VALUE.encode() in followed,
                    "Adminer HTML echoed the WordPress database password",
                )

    def test_adminer_bundle_does_not_register_sqlite(self):
        source = (ROOT / "src/database/adminer.php").read_bytes()
        sqlite_markers = (
            b'$kc["sqlite"]',
            b'$kc["sqlite2"]',
            b'add_driver("sqlite"',
            b"add_driver('sqlite'",
            b'$drivers["sqlite"]',
            b"$drivers['sqlite']",
        )
        self.assertFalse(
            any(marker in source for marker in sqlite_markers),
            "vendored Adminer still registers a SQLite driver",
        )

    def test_adminer_rejects_sqlite_driver(self):
        with self.server() as port:
            status, headers, _ = self.login(port)
            self.assertEqual(status, 302)
            cookie = self.session_cookie(headers)
            sqlite_path = str(self.sqlite_db)
            get_status, _, get_body = self.request(
                port,
                ENTRY + "database.php?" + urlencode({"sqlite": sqlite_path, "username": ""}),
                cookie=cookie,
            )
            post_status, post_headers, post_body = self.request(
                port,
                ENTRY + "database.php",
                {
                    "auth[driver]": "sqlite",
                    "auth[server]": sqlite_path,
                    "auth[username]": "",
                    "auth[password]": DB_FIXTURE_VALUE,
                    "auth[db]": sqlite_path,
                },
                cookie,
            )
            location = post_headers.get("Location") or ""
            self.assertNotIn("sqlite=", location)
            for body in (get_body, post_body):
                self.assertFalse(b"jush-sqlite" in body, "Adminer selected the SQLite driver")
                self.assertFalse(
                    b"cloud_apps_sqlite_probe" in body,
                    "Adminer opened the SQLite probe database",
                )
                self.assertFalse(
                    DB_FIXTURE_VALUE.encode() in body,
                    "Adminer HTML echoed the WordPress database password",
                )
            self.assertIn(get_status, (401, 403, 302))
            self.assertIn(post_status, (401, 403, 302))

    def test_adminer_rejects_credentials_that_do_not_match_the_session(self):
        with self.server() as port:
            status, headers, _ = self.login(port)
            self.assertEqual(status, 302)
            cookie = self.session_cookie(headers)
            status, _, output = self.request(
                port,
                ENTRY + "database.php?server=localhost&username=dummy_user&db=dummy_db",
                {
                    "auth[driver]": "server",
                    "auth[server]": "localhost:/nonexistent-cloud-apps-test.sock",
                    "auth[username]": "dummy_user",
                    "auth[password]": "wrong-password",
                    "auth[db]": "dummy_db",
                },
                cookie,
            )
            self.assertIn(status, (401, 403))
            self.assertFalse(
                DB_FIXTURE_VALUE.encode() in output,
                "Adminer HTML echoed the WordPress database password",
            )


if __name__ == "__main__":
    if not (ROOT / "vendor/autoload.php").is_file():
        raise SystemExit("run composer install first")
    unittest.main()
