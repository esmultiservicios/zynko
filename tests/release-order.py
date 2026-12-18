"""Test cPanel admission locally with existing Git objects. No new commits, remote or server."""
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import time

ROOT = Path(__file__).resolve().parents[1]


def check(home, php):
    source = home / "stage"
    private = home / "credentials/zynko/releases"
    for path in [source, private, home / "live/storage", home / "live/public"]:
        path.mkdir(parents=True)
    env = {**os.environ, "GIT_CONFIG_GLOBAL": os.devnull, "GIT_CONFIG_NOSYSTEM": "1",
           "GIT_NO_LAZY_FETCH": "1", "GIT_TERMINAL_PROMPT": "0", "GIT_ALLOW_PROTOCOL": "file"}
    for key in ("GIT_DIR", "GIT_WORK_TREE", "GIT_INDEX_FILE", "GIT_OBJECT_DIRECTORY"):
        env.pop(key, None)

    def git(*args, directory=source):
        return subprocess.check_output(["git", *args], cwd=directory, env=env, timeout=30).decode().strip()

    sha = git("rev-parse", "HEAD", directory=ROOT)
    objects = Path(git("rev-parse", "--absolute-git-dir", directory=ROOT)) / "objects"
    git("init", "-q", "-b", "main")
    env["GIT_ALTERNATE_OBJECT_DIRECTORIES"] = str(objects)
    git("config", "core.autocrlf", "false")
    git("config", "remote.origin.url", "git@github.com:esmultiservicios/zynko.git")
    git("config", "receive.hideRefs", "refs/")
    git("update-ref", "refs/heads/main", sha)
    git("update-ref", "refs/remotes/origin/main", sha)
    git("read-tree", sha)
    git("checkout-index", "--all")
    assert not git("status", "--porcelain")
    assert "--submit </dev/null || exit $?" in (ROOT / ".cpanel.yml").read_text()
    cmd = [php, "tests/release-admission.php", str(home), sha]

    def invoke(action):
        return subprocess.check_output(cmd + [action], cwd=ROOT, env=env, timeout=40).decode()

    print(invoke("setup").strip())
    if "--setup-only" in sys.argv[2:]:
        return
    for mode in ("success", "base", "policy", "dirty", "branch"):
        child = subprocess.Popen(cmd + ["submit"], cwd=ROOT, env=env, stdout=subprocess.PIPE,
                                 stderr=subprocess.PIPE)
        try:
            request = private / "request.json"
            for _ in range(250):
                if request.exists() or child.poll() is not None:
                    break
                time.sleep(.04)
            assert request.exists(), "missing request"
            signed = json.loads(request.read_bytes())[0]
            assert signed[:2] == ["deploy", sha] and len(signed[4]) == 64
            active = private / "active.json"
            previous = active.read_bytes()
            if mode == "base":
                active.write_text(json.dumps({"sha": "a" * 40}))
            if mode == "dirty":
                (source / "qa.txt").write_text("changed")
            if mode == "branch":
                git("update-ref", "refs/remotes/origin/main", git("rev-parse", "HEAD^"))
            invoke(mode)
            out, err = child.communicate(timeout=10)
            expected = 0 if mode == "success" else 1
            assert child.returncode == expected and f"resultado={expected}".encode() in out, (out, err)
            assert not request.exists() and not (private / "claimed.json").exists()
            if mode == "success":
                assert "recibo=0" in invoke("status")
            else:
                assert not (private / "pending.json").exists()
            active.write_bytes(previous)
            if mode == "dirty":
                (source / "qa.txt").unlink()
            if mode == "branch":
                git("update-ref", "refs/remotes/origin/main", sha)
            print("OK signed cPanel request", mode, "exit", expected)
        finally:
            if child.poll() is None:
                child.kill()
                child.wait()
    assert not (private / "order.json").exists()
    assert git("rev-parse", "HEAD") == sha


if __name__ == "__main__":
    with tempfile.TemporaryDirectory(prefix="zynko-panel-") as tmp:
        check(Path(tmp), sys.argv[1])
