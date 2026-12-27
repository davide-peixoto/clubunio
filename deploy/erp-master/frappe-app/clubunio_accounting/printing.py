"""Use only the native Swiss application and confirmed company bank settings."""
import base64
import frappe


def clubunio_slips(doc):
    if (doc.doctype != 'Sales Invoice' or doc.docstatus != 1 or doc.is_return
            or doc.is_opening == 'Yes' or doc.currency != 'CHF' or not doc.customer_address
            or not doc.outstanding_amount or doc.outstanding_amount <= 0
            or doc.company != frappe.conf.get('clubunio_company')
            or not frappe.conf.get('clubunio_qr_approved')):
        return []
    from swiss_accounting_software import qr_bill as qr
    if not frappe.db.exists('Swiss QR Bill Settings',doc.company):
        return []
    settings = frappe.get_doc('Swiss QR Bill Settings',doc.company)
    if not settings.bank_account or not frappe.db.exists('Bank Account', {
        'name':settings.bank_account,'company':doc.company,'disabled':0,'is_company_account':1}):
        return []
    if qr.should_create_qr_per_payment_term(doc) and doc.outstanding_amount != doc.grand_total:
        return []
    result=[]
    for entry in qr.get_qr_bill_entries(doc):
        bill=qr.build_qr_bill(doc,amount=entry['amount'],installment=entry.get('installment'))
        svg=qr.render_qr_bill_svg(bill,qr.get_qr_language(doc.language or 'de'))
        result.append(base64.b64encode(svg.encode()).decode('ascii'))
    return result
