try:
    label="QA Stock Received But Not Billed"
    name=change(frappe,label)
    print("PASS prepare")
    change(frappe,label,reverse=True)
    assert not frappe.db.exists("Account",name)
    print("PASS reverse")
finally:
    frappe.db.rollback()
