app_name="clubunio_accounting"
app_title="ClubUnio Accounting"
app_description="Stage accounting"
app_email="stage@example.invalid"
app_publisher="ClubUnio"
app_license="GPL-3.0"
auth_hooks=["clubunio_accounting.sso.authorize_erp_request"]
persistent_cache_keys=["clubunio:erp-oidc:session:","clubunio:erp-oidc:state:"]

boot_session = "clubunio_accounting.stage_policy.boot"
doc_events = {"Company": {key: "clubunio_accounting.stage_policy.company_guard"
                          for key in ("validate", "on_trash", "before_rename")}}
has_permission = {key: "clubunio_accounting.stage_policy.setup_permission"
                  for key in ("Company", "Letter Head", "Email Template", "Print Format")}

# Stage module roles: filter the native setup group after workspace resolution.
boot_session = [boot_session, "clubunio_accounting.cu_navigation.boot"]
override_whitelisted_methods = {
    **globals().get("override_whitelisted_methods", {}),
    "frappe.desk.desktop.get_desktop_page": "clubunio_accounting.cu_navigation.desktop",
}
doc_events["Company"]["before_insert"] = doc_events["Company"]["validate"]
