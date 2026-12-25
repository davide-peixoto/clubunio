"""Frappe 16 UI-only update. Run in sites via the sealed operator."""
import base64,hashlib,json,sys,os
from pathlib import Path
import frappe
from frappe.installer import update_site_config

site='erp.clubunio.com'
icon='/files/clubunio-app-icon-32.png'
css=['/files/clubunio-desk-v5.css']
root=Path(site)/'public/files'
config=Path(site)/'site_config.json'
frappe.init(site=site)
frappe.connect()
require(frappe.local.site==site and not frappe.conf.get('clubunio_stage_tenant'),'site')
require('erpnext' in frappe.get_installed_apps(),'apps')
require(frappe.db.count('Company')==1 and not frappe.db.count('GL Entry'),'Expected unused installation')
require(len(terms)==151 and len(assets)==5,'manifest')
old=json.loads(config.read_text())
created=[]
added={}
changed=False
try:
    if mode=='install':
        require('app_include_css' not in old and not frappe.conf.app_include_css,'CSS already configured')
        require(not frappe.db.get_single_value('Website Settings','favicon'),'Existing favicon')
        require(root.is_dir() and not root.is_symlink(),'Asset root')
        for name,raw in assets.items():
            require(Path(name).name==name and name.startswith('clubunio-'),'asset path')
            p=root/name
            with p.open('xb') as f:
                created.append(p)
                f.write(base64.b64decode(raw))
            p.chmod(0o644)
        original=translations('de')
        en=translations('en')
        for key,value in terms.items():
            source,_,context=key.partition(':')
            require(value and sorted(PARAM.findall(source))==sorted(PARAM.findall(value)),'placeholder')
            if original.get(key):
                continue
            fields=dict(language='de',source_text=source,context=context or None)
            require(not frappe.db.exists('Translation',fields),'translation conflict')
            doc=frappe.get_doc(dict(doctype='Translation',translated_text=value,**fields)).insert()
            added[key]=doc.name
        frappe.db.set_single_value('Website Settings','favicon',icon)
        clear_cache()
        de=translations('de')
        require(all(de.get(k)==v for k,v in original.items()) and translations('en')==en,'catalogue drift')
        require(all(de.get(k)==terms[k] for k in added),'translation values')
        user_menus(de)
        audit(de)
        require(json.loads(config.read_text())==old,'configuration drift')
        update_site_config('app_include_css',css)
        changed=True
        require(json.loads(config.read_text())==dict(old,app_include_css=css),'settings changed')
        frappe.clear_cache()
        frappe.db.commit()
        print(json.dumps(dict(inserted=added)))
    else:
        require(mode=='verify' and frappe.conf.app_include_css==css,'CSS not active')
        require(frappe.db.get_single_value('Website Settings','favicon')==icon,'favicon')
        for name,raw in assets.items():
            require((root/name).read_bytes()==base64.b64decode(raw),'asset')
        de=translations('de')
        en=translations('en')
        require(all(de.get(k) and en.get(k,k.split(':')[0])==k.split(':')[0] for k in terms),'language')
        user_menus(de)
        audit(de)
        print('verified')
except Exception:
    frappe.db.rollback()
    if changed and json.loads(config.read_text())==dict(old,app_include_css=css):
        update_site_config('app_include_css',None)
    for path in created:
        if path.read_bytes()==base64.b64decode(assets[path.name]):
            path.unlink()
    clear_cache()
    raise
finally:
    frappe.destroy()
