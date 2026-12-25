"""Install the reviewed design on the isolated 264 site. Run locally from the repo."""
from pathlib import Path
import hashlib
import json
import shlex
import subprocess

ROOT = Path(__file__).resolve().parents[3]
CONTAINER = "clubunio-erp-stage-264-web-1"
SITE = "club-6cb48bac5be54fec9156b7161920c40f.erp-stage.internal"
BENCH = "/home/frappe/frappe-bench"
FILES = {
    "clubunio-desk-v5.css": "deploy/erpnext-theme/desk.css",
    "clubunio-symbol-v1.svg": "public/brand/blue-v1/clubunio-symbol.svg",
    "clubunio-horizontal-v3.svg": "public/brand/blue-v1/clubunio-logo-horizontal.svg",
    "clubunio-white-v3.svg": "public/brand/blue-v1/clubunio-logo-horizontal-white.svg",
    "clubunio-app-icon-32.png": "resources/brand/blue-v1/clubunio-app-icon-32.png",
}
CSS = ["/files/clubunio-desk-v5.css"]
ICON = "/files/clubunio-app-icon-32.png"


def remote(*args, data=b""):
    return subprocess.run(["ssh","-o","BatchMode=yes","admin@svs-pi-server",shlex.join(args)],
                          check=True,input=data,stdout=subprocess.PIPE).stdout


def run(*args, data=b""):
    return remote("sudo","-n","docker","exec","-i","-w",BENCH+"/sites",CONTAINER,*args,data=data)


def bench(code):
    return run(BENCH+"/env/bin/python","-B","-",data=("""
import frappe
frappe.init(site=%r)
frappe.connect()
assert frappe.conf.clubunio_stage_tenant==264
assert frappe.get_all("Company", pluck="name")==["FC Auenblick Stage"]
assert frappe.conf.app_include_css in (None,[],%r)
assert frappe.db.get_single_value("Website Settings","favicon") in (None,"",%r)
"""%(SITE,CSS,ICON)+code+"\nfrappe.destroy()\n").encode())


def main():
    bench("")
    for name, path in FILES.items():
        data=(ROOT/path).read_bytes()
        if name.endswith(".css"):
            data=data.replace(b"\r\n",b"\n")
        run(BENCH+"/env/bin/python","-B","-c",
            "import sys,pathlib; p=pathlib.Path(sys.argv[1]); b=sys.stdin.buffer.read();"
            " assert not p.is_symlink() and b and (not p.exists() or p.read_bytes()==b);"
            " p.exists() or p.open('xb').write(b)",SITE+"/public/files/"+name,data=data)
    address=remote("sudo","-n","docker","inspect","clubunio-erp-stage-264-frontdoor-1",
                   "--format",'{{(index .NetworkSettings.Networks "clubunio-erp-stage-264_stage-private-edge").IPAddress}}').decode().strip()
    import ipaddress
    if not ipaddress.ip_address(address).is_private:
        raise ValueError("Internal frontdoor required")
    for name,path in FILES.items():
        actual=remote("curl","--fail","--silent","--show-error","--max-time","10","-H","Host: "+SITE,
                      f"http://{address}:8080/files/{name}")
        expected=(ROOT/path).read_bytes()
        if name.endswith(".css"):
            expected=expected.replace(b"\r\n",b"\n")
        if actual!=expected:
            raise ValueError(name)
        print(name,hashlib.sha256(actual).hexdigest())
    # Pin the catalogue to a content-addressed, non-public temporary file.
    design=ROOT/"deploy/erp-readiness/design"
    data=(design/"de.json").read_bytes()
    tmp="/tmp/cu264-"+hashlib.sha256(data).hexdigest()+".json"
    run(BENCH+"/env/bin/python","-B","-c",
        "import pathlib,sys; p=pathlib.Path(sys.argv[1]); d=sys.stdin.buffer.read();"
        " assert not p.is_symlink() and (not p.exists() or p.read_bytes()==d);"
        " p.exists() or p.open('xb').write(d)",tmp,data=data)
    print(run(BENCH+"/env/bin/python","-B","-","264",tmp,"--apply",
              data=(design/"catalogue.py").read_bytes()).decode().strip())
    run("bench","--site",SITE,"set-config","-p","app_include_css",json.dumps(CSS))
    bench(f"""
assert frappe.conf.app_include_css=={CSS!r}
frappe.db.set_single_value("Website Settings","favicon",{ICON!r})
frappe.db.commit()
frappe.clear_cache()
""")
    bench(f"""
assert frappe.conf.app_include_css=={CSS!r}
assert frappe.db.get_single_value("Website Settings","favicon")=={ICON!r}
""")
    print("Stage 264 theme and favicon verified")


if __name__=="__main__":
    main()
