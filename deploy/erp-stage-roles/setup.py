"""Run from bench/sites using the Stage web container Python."""
import frappe
from frappe.permissions import add_permission
from frappe.translate import clear_cache, get_all_translations

site = "sv-sissach-erp-pilot.stage.clubunio.com"
frappe.init(site=site)
frappe.connect()
assert frappe.conf.clubunio_stage_tenant == 253
assert frappe.get_all("Company", pluck="name") == ["SV Sissach – ERPNext Pilot"]
labels = {
    "New Payment Entry": "Neue Zahlung",
    "New Journal Entry": "Neuer Buchungssatz",
    "New Customer": "Neuer Kunde",
    "New Item": "Neuer Artikel",
    "Sales Invoiced": "Fakturierte Verkäufe",
    "Payments Received": "Erhaltene Zahlungen",
    "Purchases Billed": "Fakturierte Einkäufe",
    "Payments Made": "Geleistete Zahlungen",
    "Orders to Deliver": "Auszuliefernde Aufträge",
    "Orders to Bill": "Abzurechnende Aufträge",
    "Purchases to Receive": "Offene Wareneingänge",
    "Purchases to Bill": "Abzurechnende Einkäufe",
    "Overdue Sales Invoices": "Überfällige Ausgangsrechnungen",
    "Open ToDos": "Offene Aufgaben",
    "Chart of Accounts": "Kontenplan",
    "Inward Order Summary": "Übersicht der Auftragseingänge",
    "Raw Materials To Be Received": "Ausstehende Rohstoffeingänge",
    "Items To Be Delivered": "Auszuliefernde Artikel",
    "Tools": "Werkzeuge",
    "Task Type": "Aufgabentyp",
    "Accounts Receivable Ageing": "Altersstruktur der Forderungen",
    "Accounts Payable Ageing": "Altersstruktur der Verbindlichkeiten",
    "Incoming Bills (Purchase Invoice)": "Eingangsrechnungen",
    "Outgoing Bills (Sales Invoice)": "Ausgangsrechnungen",
    "Your budgets against how you actually spent.": "Budget im Vergleich zu den tatsächlichen Ausgaben.",
    "Your budgets against how you actually spent": "Budget im Vergleich zu den tatsächlichen Ausgaben",
    "Your budgets against what you actually spent.": "Budget im Vergleich zu den tatsächlichen Ausgaben.",
    "Hide": "Ausblenden",
    "Sales Invoice": "Ausgangsrechnung",
    "Purchase Invoice": "Eingangsrechnung",
    "Search": "Suchen",
}
permissions = {
    "CU253 Sales": (["Sales Invoice"], ["Customer", "Item", "Account", "Cost Center", "Payment Terms Template", "Sales Taxes and Charges Template"]),
    "CU253 Purchase": (["Purchase Invoice"], ["Supplier", "Item", "Account", "Cost Center", "Payment Terms Template", "Purchase Taxes and Charges Template"]),
    "CU253 Assets": (["Asset", "Asset Movement"], ["Company", "Asset Category", "Location", "Item", "Cost Center"]),
    "CU253 ERP Admin": ([], []),
}
try:
    for role, (docs, reference) in permissions.items():
        if not frappe.db.exists("Role",role):
            frappe.get_doc(dict(doctype="Role", role_name=role,desk_access=1)).insert()
        for dt in docs+reference:
            filters=dict(parent=dt,role=role,permlevel=0)
            if not frappe.db.exists("Custom DocPerm",filters):
                name=add_permission(dt,role)
                if dt in docs:
                    frappe.db.set_value("Custom DocPerm",name,dict(write=1,create=1,submit=1,print=1))
                frappe.clear_cache(doctype=dt)
    de=get_all_translations("de")
    for key,text in labels.items():
        if de.get(key,key)!=key or frappe.db.exists("Translation",dict(language="de",source_text=key)):
            continue
        frappe.get_doc(dict(doctype="Translation",language="de",source_text=key,translated_text=text)).insert()
    frappe.db.commit()
    clear_cache()
    frappe.clear_cache()
    print("DE",sum(get_all_translations("de").get(k,k)!=k for k in labels),len(labels))
finally:
    frappe.destroy()
