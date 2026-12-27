"""Offline UI fixture test. Pull only installed CSS from Stage 253, never sessions or HTML."""
import json
import os
import re
import shutil
import subprocess
import tempfile
from pathlib import Path

REPO = Path(__file__).resolve().parents[3]
CHROME = Path(os.environ.get("PROGRAMFILES", "C:/Program Files")) / "Google/Chrome/Application/chrome.exe"


def styles(path):
    return subprocess.check_output(["ssh", "-o", "BatchMode=yes", "admin@svs-pi-server",
        "sudo docker exec clubunio-erp-stage-253-web-1 cat sites/assets/"+path])


def main():
    with tempfile.TemporaryDirectory(prefix="cu253-css-") as folder:
        base = Path(folder)
        assets = json.loads(styles("assets.json"))
        for key in ("desk", "report", "erpnext"):
            path = assets[key+".bundle.css"]
            if not re.fullmatch(r"/assets/(frappe|erpnext)/dist/css/"+key+r"\.bundle\.[A-Za-z0-9]+\.css", path):
                raise ValueError("CSS bundle not found")
            (base/(key+".css")).write_bytes(styles(path.removeprefix("/assets/")))
        for src, dst in [("symbol","symbol-v1"), ("logo-horizontal","horizontal-v3"), ("logo-horizontal-white","white-v3")]:
            shutil.copy(REPO/"public/brand/blue-v1"/("clubunio-"+src+".svg"),base/("clubunio-"+dst+".svg"))
        shutil.copy(REPO/"deploy/erpnext-theme/desk.css",base/"cu.css")
        page = Path(__file__).with_name("fixture.html").read_text(encoding="utf8")
        (base/"index.html").write_text(page,encoding="utf8")
        result = subprocess.run([str(CHROME), "--headless", "--no-first-run", "--disable-background-networking",
            "--disable-gpu", "--user-data-dir="+str(base/"chrome"), "--window-size=1460,900",
            "--virtual-time-budget=5000", "--dump-dom", (base/"index.html").as_uri()],
            stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=45, check=True)
        log = re.search(r'<pre id="results">([^<]*)</pre>',result.stdout.decode("utf8"))
        if not log:
            raise ValueError("No test results")
        summary = json.loads(log[1])
        print(json.dumps(summary,ensure_ascii=False))
        if summary["tests"] != 48 or summary["errors"]:
            raise RuntimeError("Browser fixture failed")


if __name__ == "__main__":
    main()
