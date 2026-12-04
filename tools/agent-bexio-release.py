"""Prepare or apply only the explicit DEV/Stage billing-agent delta, preserving native variants."""
import base64
import hashlib
import json
from pathlib import Path
import shlex
import subprocess
import sys
import tempfile

NAMES = ['app/ClubUnio/Assistant/AssistantActionTools.php', 'app/ClubUnio/Assistant/AssistantReadTools.php', 'app/ClubUnio/Assistant/AssistantProvider.php', 'app/ClubUnio/Assistant/AssistantBexioEnvironment.php', 'app/ClubUnio/Assistant/AssistantBexioTransfer.php', 'app/ClubUnio/Services/AccountingProvider.php', 'app/ClubUnio/Services/BexioInvoiceVerification.php', 'app/ClubUnio/Services/BexioDispatchTrialService.php', 'app/ClubUnio/Services/BexioInvoiceTransferService.php', 'lang/de.json', 'lang/en.json', 'lang/de/assistant_bexio.php', 'lang/en/assistant_bexio.php', 'database/clubunio/2026_12_04_090000_assistant_bexio_transfers.php', 'tools/agent-billing-native-qa.php']


def main():
    env, mode = sys.argv[1:]
    assert env in ["dev", "stage"] and mode in ["prepare", "apply"]
    dev = env == "dev"
    host = "admin@svs-pi-server" if dev else "root@vps.clubunio.com"
    root = "/var/www/svs-laravel/current" if dev else "/home/runcloud/webapps/ClubUnioStage"
    work = Path("storage/framework/testing/agent-bexio-20261204")
    work.mkdir(parents=True, exist_ok=True)
    payload = work / ("payload-" + env + ".json")
    remote = "/tmp/clubunio-agent-bexio-20261204" if dev else "/root/clubunio-releases/agent-bexio-20261204"
    if mode == "prepare":
        names = NAMES
        code = "from pathlib import Path;import json,base64;r=Path(" + repr(root) + ");print(json.dumps({n:base64.b64encode((r/n).read_bytes()).decode()if(r/n).is_file()else None for n in " + repr(names) + "}))"
        native = json.loads(subprocess.check_output(["ssh", "-o", "BatchMode=yes", host, ("sudo -n " if dev else "") + "python3 -c " + shlex.quote(code)]))
        feature = subprocess.check_output(["git", "rev-parse", "e129f9ca"]).decode().strip()
        files = {}; before = {}

        def content(ref, name):
            result = subprocess.run(["git", "show", ref + ":" + name], capture_output=True)
            return None if result.returncode else result.stdout.replace(b"\r\n", b"\n").replace(b"clubora.", b"clubunio.")

        for n in names:
            actual = base64.b64decode(native[n]) if native[n] is not None else None
            before[n] = hashlib.sha256(actual).hexdigest() if actual is not None else None
            base = content("8f7c9083", n)
            new = content(feature, n) if n != "tools/agent-billing-native-qa.php" else Path(n).read_bytes().replace(b"\r\n", b"\n")
            assert new is not None
            if n in ["lang/de.json", "lang/en.json"]:
                current = json.loads(actual); original = json.loads(base); changed = json.loads(new)
                for key, value in changed.items():
                    if original.get(key) != value:
                        assert key not in current or current[key] == value, "Translation conflict: " + key
                        current[key] = value
                out = (json.dumps(current, ensure_ascii=False, indent=4) + "\n").encode()
            elif base is None:
                assert actual is None or actual.replace(b"\r\n", b"\n") == new, "Unexpected new native file: " + n
                out = new
            else:
                assert actual is not None
                with tempfile.TemporaryDirectory() as folder:
                    paths = [Path(folder) / item for item in ["native", "base", "feature"]]
                    for path, data in zip(paths, [actual.replace(b"\r\n", b"\n"), base, new]):
                        path.write_bytes(data)
                    merged = subprocess.run(["git", "merge-file", "--stdout", *map(str, paths)], capture_output=True)
                    if merged.returncode:
                        (work / (env + "-" + Path(n).name + ".conflict")).write_bytes(merged.stdout)
                        raise RuntimeError("Native merge conflict: " + n)
                    out = merged.stdout
            files[n] = base64.b64encode(out).decode()
        payload.write_text(json.dumps(dict(target=env, source_commit=feature, before=before, files=files)))
        subprocess.run(["ssh", "-o", "BatchMode=yes", host, "umask 077 && mkdir -p " + remote], check=True, capture_output=True)
        for local, name in [("deploy/agent-bexio-dev-stage.py", "source.py"), (str(payload), "payload.json")]:
            subprocess.run(["scp", "-q", local, host + ":" + remote + "/" + name], check=True, capture_output=True)
        print(json.dumps(dict(target=env, prepared=True, files=len(files))))
    else:
        command = ["python3", remote + "/source.py", env, remote + "/payload.json", hashlib.sha256(payload.read_bytes()).hexdigest()]
        result = subprocess.run(["ssh", "-o", "BatchMode=yes", host, ("sudo -n " if dev else "") + shlex.join(command)], capture_output=True)
        (work / (env + "-private.log")).write_bytes(result.stdout + result.stderr)
        if result.returncode:
            print(result.stderr.decode(errors="replace"))
            raise RuntimeError("Native release rolled back or rejected; private log retained")
        receipt = json.loads(result.stdout)
        evidence = Path("deploy/evidence/agent-bexio-20261204")
        evidence.mkdir(parents=True, exist_ok=True)
        (evidence / (env + ".json")).write_text(json.dumps(receipt, indent=2) + "\n")
        print(json.dumps(receipt))


if __name__ == "__main__":
    main()
