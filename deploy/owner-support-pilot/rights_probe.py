"""Loaded only by deploy/owner-support-test/pi-copy.py in the disposable Pi network."""
def acceptance(p):
    import hashlib
    import re
    import sys
    from types import ModuleType
    import frappe

    scope = {}
    exec(p["configure"], scope)
    check = scope["require"]
    scope["guard"](True)
    install = scope["install"]
    editor, approver, reply = scope["EDITOR"], scope["PUBLISHER"], scope["REPLY"]
    tables = ["User", "Issue", "Customer", reply, "Sales Invoice", "Payment Entry", "User Permission", "Email Queue"]

    def counts():
        return {d: frappe.db.count(d) for d in tables}

    before = counts()
    first = install(probe=True)
    check(first["new_roles"] == 2 and first["new_rules"] == 6, "Expected clean pilot")
    check(install(probe=True)["new_roles"] == 0 and before == counts(), "Idempotence")
    frappe.db.rollback()
    for dt in scope["POLICY"]:
        frappe.clear_cache(doctype=dt)
    check(not frappe.db.exists("Role", editor) and before == counts(), "Rehearsal rollback")
    install(probe=True)
    frappe.db.commit()  # Isolated clone only. The synthetic cases below always roll back.

    def denied(user, issue):
        check(not frappe.has_permission("Issue", "read", doc=issue, user=user)
              and not frappe.has_permission("Issue", "write", doc=issue, user=user), "Other case visible")

    def person(local):
        return frappe.get_doc({"doctype": "User", "email": local + "@example.invalid", "first_name": local,
                               "send_welcome_email": 0, "enabled": 1}).insert().name

    # Proof only in the disposable restore. A real deployment would require
    # a versioned Frappe app with two Issue doc_events, not a role expansion.
    def preserve_link(doc, method):
        if not doc.is_new():
            return
        actor = frappe.session.user
        match = re.fullmatch(r"owner-interface-(dev|stage)@example\.invalid", actor)
        if not match:
            return
        prefix = "clubunio:owner:clubunio-" + match.group(1) + ":"
        ref = doc.custom_clubunio_tenant_reference
        check(actor == doc.owner and scope["API_ROLE"] in frappe.get_roles(actor)
              and re.fullmatch(prefix + r"tenant:[1-9][0-9]*", ref or "")
              and (doc.custom_clubunio_owner_reference or "").startswith(prefix + "ticket:"), "Origin mismatch")
        if method == "before_validate":
            check(doc.customer and frappe.db.get_value("Customer", doc.customer,
                  "custom_clubunio_owner_reference") == ref, "Customer mismatch")
            doc.flags.qa_customer = doc.customer
        elif method == "before_save":
            check(not doc.customer or doc.customer == doc.flags.qa_customer, "Conflicting customer")
            doc.customer = doc.flags.qa_customer

    def register_probe():
        module = ModuleType("frappe.cu_rights_probe")
        module.preserve_link = preserve_link
        sys.modules[module.__name__] = module
        events = frappe.get_doc_hooks().setdefault("Issue", {})
        for event in ("before_validate", "before_save"):
            events.setdefault(event, []).append("frappe.cu_rights_probe.preserve_link")

    try:
        users = [person(name) for name in ("cuagent", "cureviewer", "cuclub")]
        writer, reviewer, outsider = users
        cases = {}
        for env in ("dev", "stage"):
            prefix = "clubunio:owner:clubunio-" + env
            frappe.set_user("owner-interface-" + env + "@example.invalid")
            customer = frappe.get_doc({"doctype": "Customer", "customer_name": "Synthetic CU " + env,
                "customer_type": "Company", "customer_group": "Commercial", "territory": "Switzerland",
                "custom_clubunio_owner_reference": prefix + ":tenant:999"}).insert()
            values = {"doctype": "Issue", "subject": "Synthetic support " + env,
                "description": "Synthetic", "customer": customer.name,
                "custom_clubunio_owner_reference": prefix + ":ticket:999",
                "custom_clubunio_tenant_reference": prefix + ":tenant:999"}
            if env == "dev":
                original = frappe.get_doc({**values, "custom_clubunio_owner_reference": prefix + ":ticket:998"}).insert()
                check(not original.customer, "Review changed website handling")
                register_probe()
            cases[env] = frappe.get_doc(values).insert()
            check(cases[env].customer == customer.name, "Scope restoration failed")
            try:
                frappe.get_doc({**values, "custom_clubunio_tenant_reference": prefix + ":tenant:888",
                                "custom_clubunio_owner_reference": prefix + ":ticket:997"}).insert()
            except RuntimeError as exc:
                check(str(exc) == "Customer mismatch", "Unexpected validation error")
            else:
                raise RuntimeError("Wrong customer accepted")
        check(cases["dev"].name != cases["stage"].name, "Duplicate case")
        for env, case in cases.items():
            other = cases["dev" if env == "stage" else "stage"]
            frappe.set_user("Administrator")
            for unassigned in users + ["Guest"]:
                denied(unassigned, case)
            approval = {(writer, env): editor, (reviewer, env): approver}

            def bind(user, role, issues):
                scope["case_scope"](user, role, env, issues, approved=approval, probe=True)

            for actor, issue in [(outsider, case.name), (writer, other.name),
                                 ("owner-interface-" + env + "@example.invalid", case.name)]:
                try:
                    bind(actor, editor, [issue])
                except RuntimeError:
                    continue
                raise RuntimeError("Invalid binding accepted")
            for _ in range(2):
                bind(writer, editor, [case.name])
                bind(reviewer, approver, [case.name])
            for user in (writer, reviewer):
                frappe.set_user(user)
                denied(user, other)
                check(frappe.get_list("Issue", pluck="name") == [case.name], "Case list leakage")
                check(frappe.has_permission("Issue", "read", doc=case), "Assigned case unavailable")
                for doctype in ("Payment Entry", "Bank Transaction", "Sales Invoice", "Quotation", "Customer"):
                    check(not any(frappe.has_permission(doctype, action) for action in ("create", "write")),
                          "Business rights")
                for action in ("share", "email", "print", "delete", "export"):
                    check(not frappe.has_permission("Issue", action, doc=case), "Excess case rights")
            frappe.set_user(writer)
            case.priority = "CU-P2"
            case.issue_type = "CU-S01-SUPPORT"
            case.save()
            draft = frappe.get_doc({"doctype": reply, "issue": case.name, "body": "Synthetic",
                                    "visible_to_club": 1}).insert()
            check(not frappe.has_permission(reply, "submit", doc=draft), "Self approval")
            other_draft = frappe.get_doc({"doctype": reply, "issue": other.name, "body": "Other"})
            check(not frappe.has_permission(reply, "create", doc=other_draft), "Cross-case draft")
            frappe.set_user(reviewer)
            check(not frappe.has_permission("Issue", "write", doc=case)
                  and not frappe.has_permission(reply, "create"), "Approver can author")
            check(not frappe.has_permission(reply, "read", doc=other_draft), "Other reply exposed")
            check(frappe.get_list(reply, pluck="name") == [draft.name], "Reply list leakage")
            draft.submit()
            check(draft.docstatus == 1 and draft.owner == writer, "Publication")
            frappe.set_user("Administrator")
            bind(reviewer, approver, [])
            bind(writer, editor, [])
            for unassigned in users:
                denied(unassigned, case)
                check(not frappe.has_permission(reply, "read", doc=draft, user=unassigned), "Revocation")
    finally:
        frappe.db.rollback()
    check(counts() == before, "Synthetic records left after rollback")
    return {"rights_sha256": hashlib.sha256(p["configure"].encode()).hexdigest(),
            "isolated_restore": True, "case_grants_checked": 2, "cross_environment_denied": True,
            "editor_approver_split": True, "revocation_denied": True, "rollback_ok": True,
            "effective_acl_preserved": True, "website_customer_cleared": True,
            "isolated_hook_only": True, "invalid_customer_denied": True}
