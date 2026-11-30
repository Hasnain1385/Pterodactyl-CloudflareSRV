#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
OUT_FILE="${ROOT_DIR}/cloudflaresrv.blueprint"

rm -f "${OUT_FILE}"

python3 - "${ROOT_DIR}" "${OUT_FILE}" <<'PY'
import os
import sys
import zipfile

root_dir = sys.argv[1]
out_file = sys.argv[2]

include_files = {'conf.yml', 'README.md', 'icon.svg'}
include_dirs = {'admin', 'app', 'dashboard', 'data', 'database', 'routers'}

with zipfile.ZipFile(out_file, 'w', compression=zipfile.ZIP_DEFLATED) as zf:
    for fname in sorted(include_files):
        fpath = os.path.join(root_dir, fname)
        if os.path.isfile(fpath):
            zf.write(fpath, arcname=fname)

    for dname in sorted(include_dirs):
        dpath = os.path.join(root_dir, dname)
        if not os.path.isdir(dpath):
            continue
        for cur_root, dirs, files in os.walk(dpath):
            dirs.sort()
            files.sort()
            for f in files:
                full_path = os.path.join(cur_root, f)
                rel_path = os.path.relpath(full_path, root_dir)
                zf.write(full_path, arcname=rel_path)

print(f"Built {out_file}")
PY
