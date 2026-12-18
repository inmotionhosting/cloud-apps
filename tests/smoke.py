"""Verify Cloud Apps entry points without a WordPress or Central connection."""

import http.client
from pathlib import Path
import socket
import subprocess
import time


ROOT = Path(__file__).resolve().parents[1]
HOST = "127.0.0.1"


def main():
    if not (ROOT / "vendor/autoload.php").is_file():
        raise SystemExit("Run composer install before the smoke test.")
    if (ROOT / "src/Cloud/config/local.php").exists():
        raise SystemExit("Run the smoke test in a clean checkout without local.php.")

    with socket.socket() as sock:
        sock.bind((HOST, 0))
        port = sock.getsockname()[1]

    with subprocess.Popen(
        ["php", "-S", f"{HOST}:{port}", "-t", str(ROOT / "apps")],
        cwd=ROOT.parent,
        stderr=subprocess.DEVNULL,
    ) as server:
        try:
            deadline = time.monotonic() + 5
            while server.poll() is None and time.monotonic() < deadline:
                try:
                    with socket.create_connection((HOST, port), timeout=0.1):
                        break
                except OSError:
                    time.sleep(0.05)
            else:
                raise RuntimeError("The PHP test server could not start.")
            routes = [
                ("/?action=logout", None, "https://www.boldgrid.com/central/cloud-wordpress"),
                ("/auth.php?action=logout", None, "https://www.boldgrid.com/central/cloud-wordpress"),
            ]
            routes.extend(
                (path, None, "https://cloudwp.dev")
                for path in (
                    "/files.php",
                    "/files/",
                    "/files/files.php",
                    "/database.php",
                    "/database/",
                    "/goaccess/",
                )
            )
            routes.extend(
                (path, "ajax=1", "https://cloudwp.dev")
                for path in ("/files.php", "/files/", "/goaccess/")
            )

            for path, body, location in routes:
                conn = http.client.HTTPConnection(HOST, port, timeout=5)
                try:
                    if body is None:
                        conn.request("GET", path)
                    else:
                        conn.request(
                            "POST", path, body, {"Content-Type": "application/x-www-form-urlencoded"}
                        )
                    response = conn.getresponse()
                    if (response.status, response.getheader("Location")) != (302, location):
                        raise RuntimeError(f"{path}: expected redirect to {location}, got HTTP {response.status}")
                finally:
                    conn.close()
            print(f"{len(routes)} Cloud Apps route checks passed.")
        finally:
            server.terminate()


if __name__ == "__main__":
    main()
