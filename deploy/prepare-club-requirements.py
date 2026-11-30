"""PREPARE ONLY: reviewed ClubUnio requirements code delta, never Git writes/DDL/remote.

Invocation is deliberately NOT part of authoring/review. Later, the parent supplies:
  --manifest <reviewed.json> --manifest-sha256 <reviewed file digest> --output <new dir>

Reviewed JSON schema (all digests refer to normalized UTF-8 source):
  {"version": 1, "tracked": [{"path": "app/...php", "head_sha256": "...",
    "current_sha256": "..."}], "new": [{"path": "app/...php", "sha256": "..."}],
    "config_flags": null}
config_flags may instead contain the EXACT complete flag plan documented in
validate_flags(). No flag is inferred or enabled by preparing or preflighting.
Only explicit manifest entries are read; no status scan, staging, SQL or mobile build.
Representatives remain disabled until their deferred adapters are separately reviewed.
"""

import argparse
import difflib
import hashlib
import json
from pathlib import Path, PurePosixPath
import re
import subprocess
import tarfile
import io


ROOT = Path(__file__).resolve().parents[1]
RELEASE = "/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1"
MIGRATIONS = [
    "2026_11_30_020010_member_representatives",
    "2026_11_30_020020_club_chat_groups",
    "2026_11_30_020030_contribution_basis",
    "2026_11_30_020040_event_eligibility",
    "2026_11_30_020050_team_material",
    "2026_11_30_020060_automatic_team_planning",
]
FEATURES = ("clubunio-representatives", "clubunio-chat-groups",
            "clubunio-event-eligibility", "clubunio-team-material", "automatic_planning")


def require(condition, message):
    if not condition:
        raise RuntimeError(message)


def digest(data):
    return hashlib.sha256(data).hexdigest()


def json_bytes(value):
    return (json.dumps(value, sort_keys=True, indent=2) + "\n").encode("utf-8")


def no_duplicate_keys(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result, "Duplicate JSON key: " + key)
        result[key] = value
    return result


def runtime_path(name):
    require(isinstance(name, str) and re.fullmatch(r"[A-Za-z0-9_./-]+", name), "Invalid runtime path")
    path = PurePosixPath(name)
    require(str(path) == name and not path.is_absolute() and ".." not in path.parts,
            "Noncanonical runtime path: " + name)
    require(not any(part.endswith('.') for part in path.parts), "Trailing-dot alias refused")
    require(not any(part.startswith(".") or part.lower() in {
        "vendor", "storage", "uploads", "tests", "node_modules", "secrets", "credentials"
    } for part in path.parts), "Private/non-runtime path refused: " + name)
    require(path.parts[0].lower() != "mobile", "Standalone mobile repository is not a backend runtime path")
    allowed = ((name.startswith(("app/", "config/", "routes/", "lang/de/", "lang/en/")) and name.endswith(".php"))
               or (name.startswith("resources/views/clubunio/") and name.endswith(".blade.php"))
               or (name.startswith("public/js/clubunio-") and name.endswith(".js")))
    require(allowed and "secret" not in name.lower() and "credential" not in name.lower(),
            "Not a reviewed runtime source path: " + name)
    return name


def normalize(data):
    require(0 < len(data) <= 4 * 1024 * 1024 and b"\0" not in data, "Empty/binary/oversized source refused")
    data.decode("utf-8", errors="strict")
    data = data.replace(b"\r\n", b"\n").replace(b"clubora.", b"clubunio.")
    require(b"\r" not in data and not data.startswith(b"\xef\xbb\xbf"), "Bare CR/BOM refused")
    require(not re.search(rb"-----BEGIN (?:[A-Z ]+ )?PRIVATE KEY-----", data), "Private key refused")
    require(data.endswith(b"\n"), "Source must end with newline for an unambiguous text patch")
    return data


def validate_flags(plan):
    if plan is None:
        return
    # Cache-only explicit selection; .env is never edited or bundled.
    expected = {"clubunio-role-mfa.enabled"}
    expected.update(key + suffix for key in FEATURES for suffix in (".enabled", ".tenant_ids"))
    require(isinstance(plan, dict) and set(plan) == expected, "Explicit complete flag plan required")
    require(plan["clubunio-role-mfa.enabled"] is False, "Role MFA MUST remain false")
    require(plan["clubunio-representatives.enabled"] is False, "Representatives MUST remain false until separate adapter review")
    for feature in FEATURES:
        enabled, tenants = plan[feature + ".enabled"], plan[feature + ".tenant_ids"]
        require(type(enabled) is bool and isinstance(tenants, list), "Invalid feature flag types")
        require(all(type(i) is int and 0 < i < 2**53 for i in tenants) and len(set(tenants)) == len(tenants),
                "Explicit distinct positive tenant IDs required")
        require(not enabled or tenants, "Enabled feature requires explicit tenant IDs")


def git(*args, missing=False):
    result = subprocess.run(["git", "--no-optional-locks", *args], cwd=ROOT,
                            capture_output=True, check=False)
    if missing and result.returncode == 128:
        return None
    require(result.returncode == 0, "Read-only Git lookup failed")
    return result.stdout


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--manifest", type=Path, required=True)
    parser.add_argument("--manifest-sha256", required=True)
    parser.add_argument("--output", type=Path, required=True)
    args = parser.parse_args()
    reviewed = args.manifest.read_bytes()
    require(digest(reviewed) == args.manifest_sha256, "Reviewed manifest changed")
    review = json.loads(reviewed, object_pairs_hook=no_duplicate_keys)
    require(set(review) == {"version", "tracked", "new", "config_flags"} and review["version"] == 1,
            "Unsupported reviewed manifest")
    validate_flags(review["config_flags"])
    require(all(isinstance(review[k], list) for k in ("tracked", "new")), "Explicit file lists required")
    require(Path(git("rev-parse", "--show-toplevel").decode().strip()).resolve() == ROOT,
            "Canonical repository required")
    head = git("rev-parse", "HEAD").decode().strip()
    blobs, tracked, new, patch = {}, [], [], []
    seen = set()
    for kind in ("tracked", "new"):
        for entry in review[kind]:
            expected = {"path", "head_sha256", "current_sha256"} if kind == "tracked" else {"path", "sha256"}
            require(isinstance(entry, dict) and set(entry) == expected, "Explicit reviewed path/digests required")
            name = runtime_path(entry["path"])
            require(name.casefold() not in seen, "Duplicate/case-aliased path")
            seen.add(name.casefold())
            source = ROOT / name
            require(source.is_file() and not any(p.is_symlink() for p in [source, *source.parents]),
                    "Symlink/missing source refused: " + name)
            current = normalize(source.read_bytes())
            prior = git("show", head + ":" + name, missing=True)
            if kind == "tracked":
                require(prior is not None, "Tracked path missing at HEAD: " + name)
                mode = git("ls-tree", head, "--", name).decode().split()[0]
                require(mode == "100644", "Only regular non-executable tracked source allowed")
                before = normalize(prior)
                require(digest(before) == entry["head_sha256"] and digest(current) == entry["current_sha256"],
                        "Reviewed HEAD/current digest mismatch: " + name)
                require(before != current, "No task delta: " + name)
                # This file's task delta changes only the model map. DEV retains its
                # equivalent inline role lists instead of HEAD's adjacent constants.
                context = 1 if name == 'app/ClubUnio/Services/ModulePermissionService.php' else 3
                if context == 1:
                    marker = b'    private const MODELS = [\n'
                    originals, updated = before.split(marker), current.split(marker)
                    require(len(originals) == len(updated) == 2, 'Exact single MODELS declaration required')
                    old_body, old_close, old_suffix = originals[1].partition(b'    ];\n')
                    new_body, new_close, new_suffix = updated[1].partition(b'    ];\n')
                    require(old_close and new_close and old_body and new_body
                            and originals[0] == updated[0] and old_suffix == new_suffix,
                            'ModulePermissionService delta outside MODELS refused; preserve existing guards')
                patch.extend(difflib.unified_diff(before.decode().splitlines(True), current.decode().splitlines(True),
                                                fromfile="a/" + name, tofile="b/" + name, n=context))
                tracked.append(name)
            else:
                require(prior is None and digest(current) == entry["sha256"], "New file is not reviewed/HEAD-new: " + name)
                new.append(name)
                blobs["new/" + name] = current
    require(0 < len(seen) <= 250, "Expected a bounded reviewed task delta")
    # A concurrent worktree/HEAD change is never silently incorporated.
    require(git("rev-parse", "HEAD").decode().strip() == head, "HEAD changed during preparation")
    for entry in review["tracked"] + review["new"]:
        expected = entry.get("current_sha256", entry.get("sha256"))
        require(digest(normalize((ROOT / entry["path"]).read_bytes())) == expected, "Source changed during preparation")
    blobs["delta.patch"] = "".join(patch).encode()
    manifest = {"version": 1, "task": "club-requirements-20261130", "environment": "dev",
                "host": "svs-pi-server", "release": RELEASE, "database": "clubunio_dev", "head": head,
                "review_sha256": digest(reviewed), "tracked": tracked, "new": new,
                "migrations": MIGRATIONS, "config_flags": review["config_flags"],
                "hashes": {name: digest(data) for name, data in blobs.items()}}
    manifest_data = json_bytes(manifest)
    requested = args.output.absolute()
    require(".." not in requested.parts and not any(p.is_symlink() for p in requested.parents), "Noncanonical output path")
    output = requested.resolve()
    require(not output.exists(), "Output must be a new directory")
    require(output.is_relative_to(ROOT / "storage" / "app"), "Preparation output must stay in canonical storage/app")
    output.mkdir(parents=True, mode=0o700)
    with tarfile.open(output / "payload.tar", "w", format=tarfile.USTAR_FORMAT) as archive:
        for name, data in {"manifest.json": manifest_data, **blobs}.items():
            member = tarfile.TarInfo(name)
            member.size, member.mode = len(data), 0o600
            archive.addfile(member, io.BytesIO(data))
    (output / "manifest.json").write_bytes(manifest_data)
    print(json.dumps({"prepared_only": True, "files": len(seen), "manifest_sha256": digest(manifest_data),
                      "bundle": str(output / "payload.tar"), "flags_applied": False, "ddl_included": False}))


if __name__ == "__main__":
    main()
