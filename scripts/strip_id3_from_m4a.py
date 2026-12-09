"""One-off: remove the ID3 tag id3v2 prepended to .m4a recordings, which breaks the MP4.

Usage: strip_id3_from_m4a.py web/files/*/*.m4a   (files without an ID3 prefix are skipped)
"""
import sys

for path in sys.argv[1:]:
    with open(path, 'rb') as f:
        data = f.read()
    if not data.startswith(b'ID3'):
        continue
    start = data.find(b'ftyp', 0, 65536) - 4  # box size field precedes the type
    assert start > 0, f'{path}: no ftyp box after ID3 tag'
    with open(path, 'wb') as f:
        f.write(data[start:])
    print(f'{path}: stripped {start} bytes')
