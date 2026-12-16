"""Exercise the file publisher in a synthetic Git checkout and DocumentRoot."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]
ACTIVE = "21f7e3c6c5682e892667bc8d2313e5d7556baa0a"
RETIRED = "app/Support/InboxPdfThumbnail.php"


def run(*command, cwd=ROOT, expect=None):
    result = subprocess.run(command, cwd=cwd, capture_output=True)
    output = (result.stdout + result.stderr).decode("utf-8", "replace")
    if expect is None:
        assert result.returncode == 0, output
    else:
        assert result.returncode != 0 and expect in output, output
    return result.stdout


def put(root, path, text):
    file = root / path
    file.parent.mkdir(parents=True, exist_ok=True)
    file.write_bytes(text)
    return file


def check(php, work):
    source, live, plans = (work / name for name in ("candidate", "live", "plans"))
    for folder in (source, live, plans):
        folder.mkdir(mode=0o700)
    run("git", "init", "-q", cwd=source)
    run("git", "config", "core.autocrlf", "false", cwd=source)
    run("git", "config", "user.name", "Release QA", cwd=source)
    run("git", "config", "user.email", "release@example.invalid", cwd=source)
    original = run("git", "show", f"{ACTIVE}:{RETIRED}")
    for path, data in (
        (".gitignore", b"/vendor/\n"),
        (".htaccess", b"# Site rules\n"),
        ("public/.htaccess", b"# Public rules\n"),
        ("public/maintenance.html", b"<h1>Mantenimiento</h1>"),
        ("database/upgrade-omnichannel.sql", b"SELECT 1;\n"),
        ("composer.lock", b"{}\n"),
        ("public/index.php", b"<?php echo 'old';\n"),
        (RETIRED, original),
        ("bin/cpanel-release.php", (ROOT / "bin/cpanel-release.php").read_bytes()),
        ("bin/ReleaseDeletions.php", (ROOT / "bin/ReleaseDeletions.php").read_bytes()),
    ):
        put(source, path, data)
        put(live, path, data)
    persistent = put(live, "storage/uploads/qa-document", b"private fixture")
    private = put(work, "credentials/qa.ini", b"private fixture")
    installed = live / RETIRED
    previous_index = (live / "public/index.php").read_bytes()
    put(source, "vendor/autoload.php", b"<?php")

    def commit(label):
        run("git", "add", "-A", cwd=source)
        run("git", "-c", "commit.gpgsign=false", "commit", "-qm", label, cwd=source)
        return run("git", "rev-parse", "HEAD", cwd=source).decode().strip()

    active = commit("Synthetic active")
    (source / RETIRED).unlink()
    new_index = b"<?php echo 'candidate';\n"
    put(source, "public/index.php", new_index)
    candidate = commit("Synthetic candidate")

    def approve(sha, removals=None, origin=active):
        if removals is None:
            removals = [{"path": RETIRED, "sha256": hashlib.sha256(original).hexdigest(), "reason": "Editor aprobado"}]
        path = put(plans, sha + ".json", json.dumps({"active": origin, "candidate": sha, "deletions": removals}).encode())
        path.chmod(0o600)
        return path

    def phase(name, job, expect=None, sha=candidate, origin=active):
        if name == "prepare":
            job.mkdir(mode=0o700)
        run(php, str(source / "bin/cpanel-release.php"), name, str(live), str(job), sha, "0", origin, str(plans),
            expect=expect)

    phase("prepare", work / "missing", "Falta el plan privado")
    assert installed.read_bytes() == original and not (live / "storage/deployment.maintenance").exists()
    approve(candidate, origin=candidate)
    phase("prepare", work / "wrong-origin", "no corresponde al SHA")
    approve(candidate, [{"path": "storage/uploads/qa-document", "sha256": "0"*64, "reason": "QA"}])
    phase("prepare", work / "private-file", "eliminación duplicada, ajena")
    approve(candidate, [{"path": RETIRED, "sha256": "0"*64, "reason": "QA"}])
    phase("prepare", work / "wrong-hash", "huella aprobada")
    approve(candidate)
    installed.write_bytes(b"live drift")
    phase("prepare", work / "drift", "huella aprobada")
    installed.write_bytes(original)
    autoload_map = put(source, "vendor/composer/autoload_classmap.php", b"<?php return ['InboxPdfThumbnail'=>'old.php'];")
    phase("prepare", work / "autoload", "Composer conserva")
    autoload_map.unlink()
    print("OK plan required, exact SHA/path/hash, live drift and Composer references")

    job = work / "first-window"
    phase("prepare", job)
    assert (job / "before" / RETIRED).read_bytes() == original
    phase("freeze", job)
    backup = job / "before" / RETIRED
    backup.write_bytes(b"damaged")
    phase("publish", job, "su respaldo cambió")
    assert installed.read_bytes() == original
    backup.write_bytes(original)
    phase("publish", job)
    assert not installed.exists() and (live / "public/index.php").read_bytes() == new_index
    phase("verify", job)
    installed.mkdir()
    phase("verify", job, "verificar un archivo regular")
    installed.rmdir()
    phase("resume", job)
    phase("rollback", job)
    phase("verify", job)
    phase("resume", job)
    assert installed.read_bytes() == original and (live / "public/index.php").read_bytes() == previous_index
    assert not (live / "storage/deployment.maintenance").exists()
    print("OK backup verified, physical deletion, candidate files, reopen and restoration after post-publish failure")

    job = work / "interrupted-window"
    phase("prepare", job)
    phase("freeze", job)
    manifest = job / "release.json"
    data = json.loads(manifest.read_text(encoding="utf-8"))
    data["phase"] = "publishing"
    manifest.write_text(json.dumps(data), encoding="utf-8")
    installed.unlink()
    phase("publish", job)
    phase("verify", job)
    phase("resume", job)
    assert not installed.exists() and persistent.read_bytes() == private.read_bytes() == b"private fixture"
    print("OK interrupted deletion resumes idempotently; private and persistent files preserved")

    put(source, "public/still-referenced.php", b"<?php InboxPdfThumbnail::render('test', []);")
    referenced = commit("Synthetic residual reference")
    approve(referenced)
    installed.write_bytes(original)
    phase("prepare", work / "reference", "conserva referencias", sha=referenced)
    (source / "public/index.php").unlink()
    denied = commit("Synthetic protected deletion")
    approve(denied)
    phase("prepare", work / "not-allowed", "fuera del ámbito", sha=denied)
    print("OK residual references and out-of-scope deletion rejected")


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--php", default="php")
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix="release-deletions-", dir=ROOT / "storage" / "tmp") as directory:
        check(args.php, Path(os.path.abspath(directory)))
