import os,json
import frappe
from provision import SECRET_ROOT, SITES, provision, ensure_pool, atomic_json

os.umask(0o077)
ensure_pool()
os.chdir(SITES)
job=json.loads((SECRET_ROOT/"job.json").read_text())
if os.environ["CLUBUNIO_ERP_POOL"] != f"clubunio-erp-stage-{job['tenant']}" or job["tenant"]==253:
    raise ValueError("Stage pool mismatch")
d=job["data"]
data={k:d[k] for k in ("company_abbr","language","fiscal_year_start","fiscal_year_end")}
data.update(environment="stage",site_uuid=job["request"],template_version=job["template"],
            legal_name=job["name"],tax_profile="non_vat",
            address={k:d[k] for k in ("street","house_number","postal_code","city")})
result=provision(frappe,data)
path=SITES/result["site"]/"site_config.json"
config=json.loads(path.read_text())
if config.get("clubunio_stage_tenant",job["tenant"])!=job["tenant"] or not config["mute_emails"] or not config["pause_scheduler"]:
    raise RuntimeError("unsafe Stage configuration")
config.update(clubunio_stage_tenant=job["tenant"],disable_password_login=1)
atomic_json(path,config)
print("Stage site ready")
