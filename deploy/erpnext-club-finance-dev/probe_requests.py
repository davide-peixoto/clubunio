"""Emit a signed request for one reproducible synthetic DEV club."""

import argparse
import base64
import hmac
import json
from pathlib import Path

from test_contract import REQUEST


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("key_file", type=Path)
    parser.add_argument("club", choices=("a", "b"))
    args = parser.parse_args()
    data = dict(REQUEST)
    if args.club == "b":
        data.update(
            site_uuid="e9bc92d0-1974-4fcb-af0b-97d6c6df333c",
            legal_name="ClubUnio DEV Proof B", company_abbr="CPB", language="en",
        )
    encoded = json.dumps(data, ensure_ascii=False, separators=(",", ":")).encode()
    print(json.dumps({
        "payload": base64.b64encode(encoded).decode(),
        "signature": hmac.digest(args.key_file.read_bytes(), encoded, "sha256").hex(),
    }))


if __name__ == "__main__":
    main()
