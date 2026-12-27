"""Apply the reader policy only to known Stage revisions after permissions.py."""
import hashlib
from pathlib import Path
import sys

tenant=sys.argv[1]
target, expected = {
    "253": ("/opt/clubunio-erp-stage-253/package/frappe-app/clubunio_accounting/policy253.py",
            "808caf1cc6eb0eb23d3270011d57583ab69d32251aad32fd2fe9a278d60c49ef"),
    "264": ("/opt/clubunio-erp-stage-264/public-app/clubunio_accounting/stage_policy.py",
            "cd8f441f3615a36706700d0cc778ec1fb7d8d3df5c462d687b6d2c1c502952fc"),
}[tenant]
target = Path(target)
if target.resolve(strict=True) != target:
    raise RuntimeError("Unexpected target path")
template = Path(__file__).with_name("policy253.py").read_text(encoding="utf-8")
source = target.read_text()
if hashlib.sha256(target.read_bytes()).hexdigest() != expected:
    raise RuntimeError("Unexpected policy revision")
if tenant == "264":
    source = source.replace('["ClubUnio Finance Office"]','["CU264 Read Only"]')
    source = source.replace('{"ClubUnio Finance Admin"}','{"ClubUnio Finance Admin", "ClubUnio Finance Office"}')
source = source[:source.index("def expected(row):")] + template[template.index("def verify_reader():"):template.index("def landing(row):")] + source[source.index("def landing(row):"):]
if tenant == "253" and source.strip() != template.strip():
    raise RuntimeError("Policy unexpectedly differs")
compile(source,str(target),"exec")
if hashlib.sha256(target.read_bytes()).hexdigest() != expected:
    raise RuntimeError("Concurrent policy change")
target.write_text(source)
print(tenant,hashlib.sha256(target.read_bytes()).hexdigest())
