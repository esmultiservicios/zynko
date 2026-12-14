"""Exercise the actual Apache rewrite rules in an isolated Laragon DocumentRoot."""
import argparse
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.request
from pathlib import Path


ROOT = Path(__file__).resolve().parent.parent


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--apache", type=Path, required=True, help="Laragon Apache directory")
    parser.add_argument("--php", required=True)
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix="zynko-maintenance-") as directory:
        site = Path(directory)
        public = site / "public"
        public.mkdir()
        storage = site / "storage"
        storage.mkdir()
        (public / "assets/img").mkdir(parents=True)
        shutil.copy(ROOT / "public/assets/img/favicon.svg", public / "assets/img")
        shutil.copy(ROOT / ".htaccess", site)
        shutil.copy(ROOT / "public/.htaccess", public)
        shutil.copy(ROOT / "public/maintenance.html", public)
        (site / "index.html").write_text("ready", encoding="ascii")
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            address = f"127.0.0.1:{sock.getsockname()[1]}"
        modules = ("authz_core", "dir", "headers", "mime", "rewrite", "setenvif")
        config = site / "httpd-local.conf"
        config.write_text(
            f'ServerRoot "{args.apache.resolve().as_posix()}"\nListen {address}\nServerName localhost\n'
            + "\n".join(f"LoadModule {name}_module modules/mod_{name}.so" for name in modules)
            + f'\nTypesConfig conf/mime.types\nPidFile "{site.as_posix()}/httpd.pid"\n'
            f'ErrorLog "{site.as_posix()}/httpd.log"\nDocumentRoot "{site.as_posix()}"\n'
            f'<Directory "{site.as_posix()}">\nRequire all granted\nAllowOverride All\n</Directory>\n'
            "DirectoryIndex index.html\n",
            encoding="utf-8",
        )
        apache = subprocess.Popen([str(args.apache / "bin/httpd.exe"), "-X", "-f", str(config)],
                                  stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        try:
            client = urllib.request.build_opener(urllib.request.ProxyHandler({}))

            def request(path, method="GET"):
                request = urllib.request.Request(f"http://{address}/{path}", method=method)
                try:
                    response = client.open(request, timeout=4)
                except urllib.error.HTTPError as error:
                    response = error
                with response:
                    return response.status, response.headers, response.read()

            for attempt in range(30):
                try:
                    assert request("index.html")[0] == 200
                    break
                except urllib.error.URLError:
                    if attempt == 29 or apache.poll() is not None:
                        raise
                    time.sleep(0.2)

            def verify_window():
                for method in ("GET", "HEAD", "POST"):
                    status, headers, body = request("index.html", method)
                    assert status == 503 and headers.get("Retry-After") == "15", (method, status, str(headers))
                    if method != "HEAD":
                        assert b"Estamos mejorando tu experiencia" in body
                assert request("assets/img/favicon.svg")[0] == 200

            administrative = storage / "administrative.maintenance"
            administrative.touch()
            verify_window()
            administrative.unlink()
            assert request("index.html")[0] == 200
            for file, flag in [(site / ".htaccess", "0"), (public / ".htaccess", "1")]:
                composed = subprocess.check_output([args.php, "-r",
                    "require 'bin/cpanel-release.php'; echo releaseGate($argv[1],$argv[2]==='1'), file_get_contents($argv[3]), releaseErrorDocument();",
                    site.as_posix(), flag, str(file)], cwd=ROOT)
                file.write_bytes(composed)
            shutil.copy(public / "maintenance.html", public / ".zynko-release-maintenance.html")
            (public / ".zynko-release-status.json").write_text('{"stage":"draining"}', encoding="ascii")
            deployment = storage / "deployment.maintenance"
            deployment.touch()
            verify_window()
            status, headers, body = request(".zynko-release-status.json")
            assert status == 200 and headers.get("Cache-Control") == "no-store" and b"draining" in body
            deployment.unlink()
            (public / ".zynko-release-status.json").unlink()
            assert request("index.html")[0] == 200
            assert request("public/.zynko-release-maintenance.html")[0] == 403
            print("OK Apache: administrative and deployment 503, Retry-After, favicon, static progress and reopening")
        except Exception:
            log = site / "httpd.log"
            if log.exists():
                print(log.read_text(errors="replace"))
            raise
        finally:
            apache.terminate()
            apache.wait(timeout=10)


if __name__ == "__main__":
    main()
