"""Reads the output of generate_spec.lua on stdin and writes cases.json beside this file.

Each export is packed as Path of Building packs its code (ImportTab.lua): zlib, then URL-safe base64.
"""
import base64
import json
import pathlib
import sys
import zlib

line = next(line for line in sys.stdin if line.startswith("@@CASES "))
cases = [
    {
        "name": case["name"],
        "code": base64.b64encode(zlib.compress(case["xml"].encode(), 9)).decode().replace("+", "-").replace("/", "_"),
        "loadouts": case["loadouts"],
    }
    for case in json.loads(line.removeprefix("@@CASES "))
]
pathlib.Path(__file__).with_name("cases.json").write_text(json.dumps(cases, indent=2, ensure_ascii=False) + "\n")
