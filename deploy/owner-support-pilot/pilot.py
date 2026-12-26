"""Run from the canonical repo. Only DEV / Stage, no runtime files installed."""
import argparse
import base64
from pathlib import Path
import subprocess

BASE = Path(__file__).resolve().parent
PI = "admin@svs-pi-server"
TARGETS = {
    "dev": (PI, "cd /var/www/svs-laravel/current && sudo -n -u www-data /usr/bin/php"),
    "stage": ("root@vps.clubunio.com", "cd /home/runcloud/webapps/ClubUnioStage && runuser -u clubunio-stage -- /RunCloud/Packages/php83rc/bin/php"),
}


def remote(host, command, data):
    subprocess.run(["ssh", "-o", "BatchMode=yes", "-o", "StrictHostKeyChecking=yes",
                    host, command], input=data, check=True, timeout=150)


def main():
    cli = argparse.ArgumentParser()
    cli.add_argument("target", choices=["owner", *TARGETS])
    cli.add_argument("mode", choices=["check", "rehearse", "apply", "verify"])
    args = cli.parse_args()
    if args.target != "owner":
        host, php = TARGETS[args.target]
        articles = base64.b64encode((BASE / "articles.json").read_bytes())
        remote(host, f"{php} -- {args.target} {args.mode}",
               (BASE / "drafts.php").read_bytes().replace(b"PILOT_ARTICLES", articles))
        return
    code = (BASE / "support.py").read_bytes() + b"\n" + (BASE / "transaction.py").read_bytes()
    remote(PI, "sudo -n docker exec -i clubunio-erp-dev-backend-1 env/bin/python - " + args.mode, code)


if __name__ == "__main__":
    main()
