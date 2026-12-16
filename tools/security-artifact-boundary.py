#!/usr/bin/env python3
"""Check actual candidate archives for development-only content."""
import hashlib
import json
from pathlib import Path, PurePosixPath
import sys
import zipfile

for directory in map(Path, sys.argv[1:]):
    manifest = json.loads((directory / "PROVENANCE.json").read_text())
    archive = directory / manifest["archive"]
    if hashlib.sha256(archive.read_bytes()).hexdigest() != manifest["archive_sha256"]:
        raise SystemExit("Artifact digest mismatch")
    with zipfile.ZipFile(archive) as package:
        names = package.namelist()
        if not names or len(names) != len(set(names)) or set(names) != set(manifest["files"]):
            raise SystemExit("Artifact inventory mismatch")
        for name in names:
            parts = PurePosixPath(name).parts
            if any(p.lower() in {".github", ".security-ci", "tests", "fixtures", "vendor", "node_modules", ".git"} for p in parts) or any(p.lower().startswith(("psalm-fixture", "php-risk-rules", "wordpress-stubs")) for p in parts):
                raise SystemExit("Development-only artifact entry: " + name)
            entry = manifest["files"][name]
            digest = entry["sha256"] if isinstance(entry, dict) else entry
            if hashlib.sha256(package.read(name)).hexdigest() != digest:
                raise SystemExit("Artifact entry digest mismatch: " + name)
        print("PASS security artifact boundary:", archive.name, len(names), "entries")
if len(sys.argv) != 3:
    raise SystemExit("Expected Native and Cloud candidate directories")
