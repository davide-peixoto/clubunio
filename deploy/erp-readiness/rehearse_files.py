"""Read-only against Stage release and application. Rehearse file rollback in temporary storage."""
from hashlib import sha256
from pathlib import Path
from tempfile import TemporaryDirectory
import json
import shutil
import subprocess

release = Path("/root/cu-erp-qa-4cfa44aa8e66")
app = Path("/home/runcloud/webapps/ClubUnioStage")
before = release / "before"


def digest(path):
    return sha256(path.read_bytes()).hexdigest() if path.exists() else None


def check(ok):
    if not ok:
        raise RuntimeError("Stage version or path mismatch")


def verify():
    check(Path.cwd() == app and release.resolve(strict=True) == release)
    check(digest(release / "release.tar") == "4cfa44aa8e66de072ebec7325dbb8a8bb23e301f985daee057b8c3b86c328f3e")
    items = json.loads((before / "restore.json").read_text())
    check(len(items) == 19)
    with TemporaryDirectory() as tmp:
        for name, (old, new) in items.items():
            live = app / name
            if name == "deploy/erpnext-onboarding/setup-worker.php":
                live = Path("/var/lib/cu-stage-253/setup-worker.php")
            copy = Path(tmp) / name
            check(copy.resolve().is_relative_to(Path(tmp)) and live.resolve(strict=True) == live)
            check(digest(live) == new == digest(release / name) and digest(before / name) == old)
            copy.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(live, copy)
            for expected, source in [(old, before), (new, release)]:
                if expected is None:
                    copy.unlink()
                else:
                    shutil.copyfile(source / name, copy)
                    subprocess.run(["php", "-l", str(copy)], check=True, stdout=subprocess.DEVNULL)
                check(digest(copy) == expected)
    print("PASS 19 Stage files, restore and reapply, PHP lint")


if __name__ == "__main__":
    verify()
