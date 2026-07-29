#!/usr/bin/env python3
"""Build a deterministic theme ZIP from the public source tree."""
from __future__ import annotations
import argparse
import hashlib
import os
from pathlib import Path
import zipfile

FIXED_TIME = (2026, 7, 29, 0, 0, 0)
EXCLUDED_NAMES = {'.DS_Store'}
EXCLUDED_PARTS = {'.git', '__pycache__'}

def iter_files(root: Path):
    for path in sorted(root.rglob('*'), key=lambda p: p.as_posix()):
        if not path.is_file():
            continue
        rel = path.relative_to(root)
        if path.name in EXCLUDED_NAMES or any(part in EXCLUDED_PARTS for part in rel.parts):
            continue
        yield path, rel

def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument('--source', default=str(Path(__file__).resolve().parents[1]))
    parser.add_argument('--output', required=True)
    args = parser.parse_args()
    root = Path(args.source).resolve()
    output = Path(args.output).resolve()
    output.parent.mkdir(parents=True, exist_ok=True)
    top = root.name
    with zipfile.ZipFile(output, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=9) as zf:
        for path, rel in iter_files(root):
            zi = zipfile.ZipInfo(f'{top}/{rel.as_posix()}', FIXED_TIME)
            zi.compress_type = zipfile.ZIP_DEFLATED
            zi.external_attr = (0o755 if os.access(path, os.X_OK) else 0o644) << 16
            zf.writestr(zi, path.read_bytes())
    digest = hashlib.sha256(output.read_bytes()).hexdigest()
    print(f'{digest}  {output.name}')

if __name__ == '__main__':
    main()
