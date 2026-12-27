"""Reconcile existing ERPNext identities. Never create accounts before the first OIDC login."""
from stage253 import *
from clubunio_accounting import policy253 as policy
from clubunio_accounting import sso
from frappe.sessions import clear_sessions
from urllib.parse import urlsplit
from types import SimpleNamespace


def reconcile(row):
    user=sso.local_user(sso.PUBLIC_HOST,row['subject'])
    profile=row['profile']
    if not db.exists('User',user):
        return 'disabled' if profile=='none' else 'lazy'
    with frappe.cache.lock('clubunio-oidc-user:'+user,timeout=30,blocking_timeout=3):
        account=frappe.get_doc('User',user)
        expected=policy.expected(row) if profile!='none' else set()
        actual={item.role for item in account.roles}
        if profile=='none':
            if account.enabled or actual or row['state']!='disabled':
                clear_sessions(user=user,keep_current=False,force=True)
                db.set_value('User',user,'enabled',0)
                db.delete('Has Role',{'parenttype':'User','parent':user})
                db.commit()
                frappe.clear_cache(user=user)
            return 'disabled'
        if not expected or account.api_key or actual-policy.MANAGED:
            clear_sessions(user=user,keep_current=False,force=True)
            db.set_value('User',user,'enabled',0)
            db.commit()
            frappe.clear_cache(user=user)
            return 'error'
        if not account.enabled or actual!=expected:
            clear_sessions(user=user,keep_current=False,force=True)
            account.set('roles',[{'role':r} for r in sorted(expected)])
            account.enabled=1
            account.save(ignore_permissions=True)
            db.commit()
            frappe.clear_cache(user=user)
        return 'active'


def exchange(updates):
    url=sso.AUTHORIZATION_URL.rsplit('/',1)[0]+'/access-sync'
    credentials=sso.site_credentials(sso.PUBLIC_HOST,frappe.conf.clubunio_finance_site_uuid)
    return sso.private_json('POST',url,headers={'Authorization':'Bearer '+credentials['authorization_bearer'],
        'Accept':'application/json'},json={'tenant':253,'updates':updates})['rows']


if __name__=='__main__':
    policy.verify_company()
    rows=exchange([])
    updates=[]
    counts=Counter()
    for row in rows:
        try:
            state=reconcile(row)
        except Exception:
            db.rollback()
            state='error'
        counts[state]+=1
        if state!=row['state']:
            updates.append(dict(account=row['account'],version=row['version'],state=state))
    if updates:
        exchange(updates)
    print(dict(counts))
    if counts['error']:
        sys.exit(1)
