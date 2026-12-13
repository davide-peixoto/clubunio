#!/usr/bin/env python3
"""Run one queued ClubUnio DEV site request from the isolated host operator."""

import base64
import hashlib
import hmac
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import sys

from contract import TEMPLATE, parse_request, technical_site, unique_object


PROJECT = "clubunio-erp-pilot-dev"


def private_file(path, limit):
    with os.fdopen(os.open(path, os.O_RDONLY | os.O_NOFOLLOW), "rb") as file:
        metadata = os.fstat(file.fileno())
        if not stat.S_ISREG(metadata.st_mode) or metadata.st_uid != os.getuid() or metadata.st_mode & 0o077:
            raise ValueError("Expected a private operator file")
        raw = file.read(limit + 1)
    if not 0 < len(raw) <= limit:
        raise ValueError("Unexpected operator file size")
    return raw


def run(command, payload, cwd, timeout):
    response = subprocess.run(command, input=payload, cwd=cwd, capture_output=True, timeout=timeout, check=True)
    if not 0 < len(response.stdout) <= 32768:
        raise ValueError("Unexpected operator response size")
    value = json.loads(response.stdout, object_pairs_hook=unique_object)
    if not isinstance(value, dict):
        raise ValueError("Unexpected operator response")
    return value


def prepare(raw, directory, secrets):
    if not 0 < len(raw) <= 4096:
        raise ValueError("Unexpected queued request size")
    request = parse_request(raw)
    key = private_file(secrets / "request-key", 256)
    if len(key) < 32:
        raise ValueError("Invalid request signing key")
    envelope = {
        "payload": base64.b64encode(raw).decode("ascii"),
        "signature": hmac.new(key, raw, hashlib.sha256).hexdigest(),
    }
    manifest = run(
        ["/usr/bin/docker", "compose", "-p", PROJECT, "run", "--rm", "-T", "--no-deps", "operator",
         "/opt/clubunio/provision.py"],
        json.dumps(envelope).encode("ascii"), directory, 1650,
    )
    site = technical_site(request)
    if any(manifest.get(key) != value for key, value in {
        "site": site, "site_uuid": request["site_uuid"], "company": request["legal_name"], "origin": f"https://{site}",
        "state": "awaiting_review", "environment": "dev", "template_version": TEMPLATE,
    }.items()) or not isinstance(manifest.get("connection"), dict):
        raise ValueError("Provisioned site does not match the request")
    record = json.loads(private_file(secrets / "sites" / f"{site}.json", 32768), object_pairs_hook=unique_object)
    connector = record["connector"]
    if record["result"] != manifest or not (
        re.fullmatch("[0-9a-f]{24}", connector["api_key"]) and re.fullmatch("[0-9a-f]{48}", connector["api_secret"])
    ):
        raise ValueError("Invalid private site binding")
    binding = run(
        ["/usr/local/libexec/clubunio-erpnext-dev-bind"],
        json.dumps({"site_uuid": request["site_uuid"], "site": site}).encode("ascii"), directory, 120,
    )
    if not re.fullmatch("[0-9a-f]{64}", binding["authorization_bearer"]):
        raise ValueError("Invalid site authorization binding")
    return {
        "manifest": manifest, "authorization_bearer": binding["authorization_bearer"],
        "api_key": connector["api_key"], "api_secret": connector["api_secret"],
    }


def main():
    if os.getuid() == 0 or not re.fullmatch(r"sha256:[0-9a-f]{64}", os.environ["CLUBUNIO_ERP_DEV_IMAGE"]):
        raise ValueError("Use the non-root DEV operator and an exact image ID")
    os.umask(0o077)
    directory = Path(os.environ["CLUBUNIO_ERP_DEV_POOL_DIRECTORY"]).resolve(strict=True)
    secrets = Path(os.environ["CLUBUNIO_ERP_DEV_SECRETS"]).resolve(strict=True)
    if secrets.stat().st_uid != os.getuid() or secrets.stat().st_mode & 0o077:
        raise ValueError("Expected private DEV secrets directory")
    print(json.dumps(prepare(sys.stdin.buffer.read(4097), directory, secrets)))


if __name__ == "__main__":
    try:
        main()
    except Exception as error:
        # The operator has protected diagnostics. Never include child output here.
        print(f"DEV ERPNext preparation failed ({type(error).__name__})", file=sys.stderr)
        raise SystemExit(1) from None
