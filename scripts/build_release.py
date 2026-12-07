#!/usr/bin/env python3
"""Build a deterministic, installable ZIP from an explicit runtime allowlist."""
from pathlib import Path
import argparse
import hashlib
import re
import zipfile

ROOT = Path(__file__).resolve().parents[1]
SLUG = "remote-update-auditor"
PLUGIN = ROOT / SLUG
FILES = (
    "LICENSE.txt", "assets/admin.css", "assets/admin.js",
    "includes/class-rua-admin.php", "includes/class-rua-audit.php",
    "includes/class-rua-operations.php", "includes/class-rua-checks.php", "includes/class-rua-reports.php",
    "readme.txt", "remote-update-auditor.php", "uninstall.php",
)


def version():
    header = (PLUGIN / f"{SLUG}.php").read_text(encoding="utf-8")
    readme = (PLUGIN / "readme.txt").read_text(encoding="utf-8")
    engine = (PLUGIN / "includes/class-rua-audit.php").read_text(encoding="utf-8")
    values = [re.search(r"^\s*\* Version: (\d+\.\d+\.\d+)\s*$", header, re.M),
              re.search(r"^Stable tag: (\d+\.\d+\.\d+)\s*$", readme, re.M),
              re.search(r"const VERSION = '(\d+\.\d+\.\d+)';", engine)]
    if any(v is None for v in values) or len({v.group(1) for v in values}) != 1:
        raise SystemExit("Version headers missing or inconsistent")
    return values[0].group(1)


def build(output, tag=None):
    v = version()
    if tag is not None and tag != f"v{v}":
        raise SystemExit(f"Release tag must be v{v}")
    output.mkdir(parents=True, exist_ok=True)
    archive = output / f"{SLUG}-{v}.zip"
    if PLUGIN.is_symlink():
        raise SystemExit("Plugin directory must not be a symlink")
    with zipfile.ZipFile(archive, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for name in sorted(FILES):
            p = PLUGIN / name
            if not p.is_file() or any(q.is_symlink() for q in [p, *p.parents] if q == PLUGIN or PLUGIN in q.parents):
                raise SystemExit(f"Missing or unsafe runtime path: {name}")
            info = zipfile.ZipInfo(f"{SLUG}/{name}", (2020, 1, 1, 0, 0, 0))
            info.create_system = 3
            info.external_attr = 0o100644 << 16
            z.writestr(info, p.read_bytes(), compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
    with zipfile.ZipFile(archive) as z:
        assert z.testzip() is None
        assert z.namelist() == [f"{SLUG}/{p}" for p in sorted(FILES)]
        for name in FILES:
            assert z.read(f"{SLUG}/{name}") == (PLUGIN / name).read_bytes()
    checksum = hashlib.sha256(archive.read_bytes()).hexdigest()
    (output / "SHA256SUMS.txt").write_text(f"{checksum}  {archive.name}\n", encoding="ascii")
    print(f"{checksum}  {archive}")
    return archive


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output", type=Path, default=ROOT / "dist")
    parser.add_argument("--tag", help="Validate against release tag, e.g. v1.0.0")
    args = parser.parse_args()
    build(args.output, args.tag)
