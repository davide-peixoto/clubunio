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
