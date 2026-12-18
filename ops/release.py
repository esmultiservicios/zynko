"""Optional, offline inventory for the owner. Never stages files or contacts a server."""
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]


def inventory():
    def git(*args):
        return subprocess.check_output(
            ["git", "--no-optional-locks", "-c", "core.fsmonitor=false", *args],
            cwd=ROOT, env={**os.environ, "GIT_NO_LAZY_FETCH": "1", "GIT_TERMINAL_PROMPT": "0"},
            stderr=subprocess.DEVNULL, timeout=60,
        ).decode("utf-8")

    head = git("rev-parse", "HEAD").strip()
    version = json.loads((ROOT / "docs/CHANGELOG.json").read_bytes())[0]["version"]
    manifest = (ROOT / "database/deployment-migrations.json").read_bytes()
    rows = git("status", "--porcelain=v1", "--no-renames", "--untracked-files=all", "-z")
    files = []
    for row in sorted(filter(None, rows.split("\0")), key=lambda value: value[3:]):
        name = row[3:]
        if re.search(r"(^|/)(\.env[^/]*|storage|uploads|vendor|\.codex[^/]*|sessions|\.user\.ini|credentials)(/|$)|\.(pem|key|pfx|zip|bak|dump)$", name, re.I):
            raise ValueError("Private path")
        path = ROOT / name
        if path.is_symlink() or not path.resolve().is_relative_to(ROOT):
            raise ValueError("Unexpected path")
        fingerprint = hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None
        files.append({"status": row[:2], "path": name, "sha256": fingerprint})
    return {"version": version, "local_head": head, "manifest_sha256": hashlib.sha256(manifest).hexdigest(),
            "declared_steps": [step["id"] for step in json.loads(manifest)["steps"]], "files": files}


if __name__ == "__main__":
    if sys.argv[1:] != ["inventory"]:
        sys.exit("Solo inventario local de lectura. Uso opcional: release.py inventory")
    try:
        print(json.dumps(inventory(), indent=2))
    except (OSError, ValueError, KeyError, subprocess.SubprocessError):
        sys.exit("No se pudo confirmar el inventario local. Revise el estado de Git y las rutas privadas.")
