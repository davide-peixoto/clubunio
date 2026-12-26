"""Finish only an empty, muted private site. Local preferences win."""
import json
from pathlib import Path
import frappe
from frappe.translate import get_all_translations
from clubunio_accounting import policy, sso
from clubunio_accounting.binding import PUBLIC_HOST, TENANT, SITE
from template import ensure_service_item, seed_chart
from provision import atomic_json
import roles

ASSETS=Path(__file__).parent/'assets'


def decorate(data):
    root=Path(frappe.get_site_path('public','files'))
    if not root.is_dir() or root.is_symlink():
        raise ValueError('public files')
    for f in ASSETS.glob('clubunio-*'):
        out=root/f.name
        if not out.exists():
            with out.open('xb') as stream:
                stream.write(f.read_bytes())
            out.chmod(0o644)
        if out.is_symlink() or out.read_bytes()!=f.read_bytes():
            raise ValueError('asset conflict')
    if not frappe.db.get_single_value('Website Settings','favicon'):
        frappe.db.set_single_value('Website Settings','favicon','/files/clubunio-app-icon-32.png')
    current=get_all_translations('de')
    for key,value in json.loads((ASSETS/'de.json').read_text()).items():
        fields={'language':'de','source_text':key}
        if not current.get(key) and not frappe.db.exists('Translation',fields):
            frappe.get_doc(dict(doctype='Translation',translated_text=value,**fields)).insert()


def articles(data):
    chart=seed_chart(frappe,data['legal_name'],data['language'])
    rows=json.loads((ASSETS.parent/'ch-club-v1.json').read_text())['accounts']
    for row in rows:
        if row['purpose'] not in ('membership_fees','operating_expense'):
            field='income_account' if row['root_type']=='Income' else 'expense_account'
            ensure_service_item(frappe,'CLU-'+row['purpose'].upper().replace('_','-'),
                                row['label'][data['language']],field,chart[row['purpose']],data['legal_name'],'Services')


def check():
    policy.verify_company()
    for key in [*policy.PROFILES,'erp_admin']:
        row={'roles':[key]}
        for role in policy.expected(row):
            if not frappe.db.exists('Role',{'name':role,'disabled':0}):
                raise ValueError('missing role '+role)
        if ('Setup' in policy.allowed([key])) != (key=='erp_admin'):
            raise ValueError('setup policy')
    if sso.desk_destination(None)!='/desk/setup/home':
        raise ValueError('landing')
    for kind in ('sales','purchase'):
        path='/desk/'+kind+'-invoice/CU-123'
        if sso.desk_destination(path)!=path:
            raise ValueError('direct link')
    if frappe.db.count('Company')!=1 or frappe.db.count('GL Entry') or not frappe.conf.mute_emails:
        raise ValueError('boundary')


def finish(data,install):
    if frappe.local.site!=SITE:
        raise ValueError('site')
    path=Path(frappe.get_site_path('site_config.json'))
    cfg=json.loads(path.read_text())
    if cfg.get('clubunio_company',data['legal_name'])!=data['legal_name'] or cfg.get('clubunio_tenant',TENANT)!=TENANT:
        raise ValueError('binding drift')
    if install:
        cfg.update(clubunio_company=data['legal_name'],clubunio_tenant=TENANT)
        frappe.conf.update(cfg)
        if not cfg.get('clubunio_sealed'):
            roles.apply()
            decorate(data)
        articles(data)
        check()
        cfg.update(clubunio_sealed=True,disable_password_login=1,host_name='https://'+PUBLIC_HOST)
        cfg.setdefault('app_include_css',['/files/clubunio-desk-v5.css'])
        frappe.db.commit()
        atomic_json(path,cfg)
        frappe.clear_cache()
    else:
        check()
        if not cfg.get('clubunio_sealed'):
            raise ValueError('not sealed')
