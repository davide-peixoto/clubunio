app_name = "clubunio_accounting"
app_title = "ClubUnio Accounting"
app_publisher = "ClubUnio"
app_description = "Site-bounded DEV accounting authentication"
app_email = "info@clubunio.com"
app_license = "GPL-3.0"

auth_hooks = ["clubunio_accounting.sso.authorize_erp_request"]

override_whitelisted_methods = {
    "swiss_accounting_software.camt_erpnext.bank_statement_import.convert_xml_to_csv":
        "clubunio_accounting.camt_endpoint.convert_xml_to_csv",
}

# Keep short-lived OIDC state and session bindings across site cache flushes.
# Redis TTL and the live membership check still apply.
persistent_cache_keys = ["clubunio:erp-oidc:session:", "clubunio:erp-oidc:state:"]

jinja = {"methods": ["clubunio_accounting.stage_print.clubunio_stage_slip"]}

boot_session = "clubunio_accounting.policy253.boot"
doc_events = {"Company": {key: "clubunio_accounting.policy253.company_guard"
                          for key in ("validate", "on_trash", "before_rename")}}
has_permission = {key: "clubunio_accounting.policy253.setup_permission"
                  for key in ("Company", "Letter Head", "Email Template", "Print Format")}

# Stage module roles: filter the native setup group after workspace resolution.
boot_session = [boot_session, "clubunio_accounting.cu_navigation.boot"]
override_whitelisted_methods = {
    **globals().get("override_whitelisted_methods", {}),
    "frappe.desk.desktop.get_desktop_page": "clubunio_accounting.cu_navigation.desktop",
}
doc_events["Company"]["before_insert"] = doc_events["Company"]["validate"]
