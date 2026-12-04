"""DEV/Stage-only pinned code delta, ACL-preserving rollback and native synthetic QA."""
import base64
import hashlib
import json
import os
from pathlib import Path
import pwd
import shutil
import socket
import subprocess
import sys
import time

NAMES = ['app/ClubUnio/Assistant/AssistantActionTools.php', 'app/ClubUnio/Assistant/AssistantReadTools.php', 'app/ClubUnio/Assistant/AssistantProvider.php', 'app/ClubUnio/Assistant/AssistantBexioEnvironment.php', 'app/ClubUnio/Assistant/AssistantBexioTransfer.php', 'app/ClubUnio/Services/AccountingProvider.php', 'app/ClubUnio/Services/BexioInvoiceVerification.php', 'app/ClubUnio/Services/BexioDispatchTrialService.php', 'app/ClubUnio/Services/BexioInvoiceTransferService.php', 'lang/de.json', 'lang/en.json', 'lang/de/assistant_bexio.php', 'lang/en/assistant_bexio.php', 'database/clubunio/2026_12_04_090000_assistant_bexio_transfers.php', 'tools/agent-billing-native-qa.php']


def main():
    assert os.geteuid() == 0 and len(sys.argv) == 4
    env, source, pin = sys.argv[1:]
    assert env in ["dev", "stage"], "PROD deliberately excluded"
    dev = env == "dev"
    root = Path("/var/www/svs-laravel/current").resolve() if dev else Path("/home/runcloud/webapps/ClubUnioStage")
    assert root.is_dir() and (socket.gethostname() == "svs-pi-server" and str(root).startswith("/var/www/svs-laravel/releases/") if dev else socket.getfqdn() == "vps.clubunio.com")
    php = "/usr/bin/php" if dev else "/RunCloud/Packages/php83rc/bin/php"
    user = "www-data" if dev else "clubunio-stage"
    payload = Path(source)
    assert hashlib.sha256(payload.read_bytes()).hexdigest() == pin
    m = json.loads(payload.read_text())
    assert m["target"] == env and set(m["files"]) == set(NAMES) == set(m["before"])
    files = {name: base64.b64decode(value) for name, value in m["files"].items()}
    os.umask(0o077)
    home = Path("/root/clubunio-releases/agent-bexio-" + env + "-" + str(time.time_ns()))
    home.mkdir(parents=True, mode=0o700)

    def sha(path):
        return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None

    def run(args, actor=False):
        result = subprocess.run((["runuser", "-u", user, "--"] if actor else []) + args, cwd=root, capture_output=True)
        if result.stderr:
            (home / "private-stderr.log").write_bytes(result.stderr)
        if result.returncode:
            (home / "private-error.log").write_bytes(result.stdout + result.stderr)
            raise RuntimeError("Native check failed; diagnostics: " + str(home / "private-error.log"))
        return result.stdout

    protected_names = [".env", ".env.postgresql.local", "bootstrap/cache/config.php", "bootstrap/cache/routes-v7.php", "composer.lock"]
    protected = {n: sha(root / n) for n in protected_names}
    prod = Path("/home/runcloud/webapps/ClubUnioProd")
    prod_hashes = {n: sha(prod / n) for n in NAMES + protected_names} if not dev else {}
    metadata = {}
    installed = []
    for n, data in files.items():
        target = root / n
        assert target.resolve().is_relative_to(root) and not target.is_symlink() and target.parent.is_dir()
        assert sha(target) == m["before"][n], "Concurrent source change: " + n
        if target.exists():
            st = target.stat()
            metadata[n] = [st.st_uid, st.st_gid, st.st_mode & 0o7777]
            backup = home / "before" / n
            backup.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(target, backup)
        else:
            metadata[n] = None
        if n.endswith(".php"):
            candidate = home / ("lint-" + str(len(metadata)) + ".php")
            candidate.write_bytes(data)
            run([php, "-l", str(candidate)])
        else:
            assert isinstance(json.loads(data), dict)
    (home / "metadata.json").write_text(json.dumps(metadata))
    try:
        for n, data in files.items():
            target = root / n
            temporary = target.with_name("." + target.name + ".agent-bexio-next")
            assert not temporary.exists()
            if target.exists():
                shutil.copy2(target, temporary)
                os.chown(temporary, *metadata[n][:2])
            temporary.write_bytes(data)
            if metadata[n] is None:
                temporary.chmod(0o640)
                if dev:
                    os.chown(temporary, 0, pwd.getpwnam(user).pw_gid)
                else:
                    run(["setfacl", "-m", "u:" + user + ":r--,g:users-rc:---", str(temporary)])
            elif "system.posix_acl_access" in os.listxattr(target):
                assert os.getxattr(target, "system.posix_acl_access") == os.getxattr(temporary, "system.posix_acl_access")
            os.replace(temporary, target)
            installed.append(n)
            run(["test", "-r", str(target)], True)
        qa_output = run([php, "tools/agent-billing-native-qa.php", str(root), env], True)
        (home / "native-qa.log").write_bytes(qa_output)
        qa = json.loads(qa_output)
        assert not qa["failed"] and qa["rollback"] and qa["persistent_fixture_rows"] == 0 and qa["outbound"] == 0
        assert all(sha(root / n) == value for n, value in protected.items()), "Protected runtime changed"
        assert all(sha(prod / n) == value for n, value in prod_hashes.items()), "PROD source changed"
        assert all(sha(root / n) == hashlib.sha256(data).hexdigest() for n, data in files.items())
        run(["systemctl", "reload", "php8.3-fpm" if dev else "php83rc-fpm"])
        url = "https://dev.clubunio.ch/up" if dev else "https://stage.clubunio.com/up"
        run(["curl", "--fail", "--silent", "--output", "/dev/null", url])
        receipt = dict(target=env, files=len(files), backup=str(home), source_commit=m["source_commit"], qa=qa,
                       protected_configuration_preserved=True, prod_files_preserved=not dev, health=200,
                       data_migration=False, hashes={n: sha(root / n) for n in files})
        (home / "complete.json").write_text(json.dumps(receipt, indent=2))
        print(json.dumps(receipt))
    except BaseException:
        for n in reversed(installed):
            target = root / n
            assert sha(target) == hashlib.sha256(files[n]).hexdigest(), "Concurrent rollback change"
            if metadata[n] is None:
                target.unlink()
            else:
                shutil.copy2(home / "before" / n, target)
                os.chown(target, *metadata[n][:2])
                os.chmod(target, metadata[n][2])
        run(["systemctl", "reload", "php8.3-fpm" if dev else "php83rc-fpm"])
        (home / "rolled-back.json").write_text(json.dumps({"target": env, "source_rollback": True}))
        raise


if __name__ == "__main__":
    main()
