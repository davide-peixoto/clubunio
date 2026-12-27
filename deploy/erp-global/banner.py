from pathlib import Path
import hashlib,os,shutil,sys,json
def candidate(path):
    raw=path.read_bytes()
    assert hashlib.sha256(raw).hexdigest() in ('3b23d98fcf41bc96416efdf6e19bf25dd5a194ab05714a30adaa7e43a21776c0','2b2e9947188c1312404fa21378b8872981c1c45483c630000afd023562ed40ef')
    key='    visible = allowed(keys)'
    src=raw.decode().replace('\r\n','\n')
    assert src.count(key)==1
    result=src.replace(key,'''    if "erp_admin" in keys:
        from .sso import session_key
        from html import escape
        import json
        state = json.loads(frappe.cache.get(session_key(frappe.session.sid)) or "{}")
        if state.get("version", 0) >= 10**15:
            label = "Supportmodus" if frappe.local.lang.startswith("de") else "Support mode"
            company = frappe.get_all("Company", pluck="name", limit_page_length=1)[0]
            for key, sidebar in info.module_sidebars.items():
                sidebar["label"] = label + " · " + escape(company) + " · " + frappe._(sidebar.get("label") or key)
''' +key)
    compile(result,str(path),'exec')
    return result.encode()
def login(path):
    raw=path.read_bytes()
    assert hashlib.sha256(raw).hexdigest() in ('701dbf217253be75069572686399bac0c372c8ff81876cd912cb9ca40e7f099d','6d6e9b5ef0fb65eba52280d5398668f72e6ffdb322e96a7159cbb9ab3937f392')
    key='        frappe.local.login_manager.login_as(user)'
    src=raw.decode().replace('\r\n','\n')
    assert src.count(key)==1
    result=src.replace(key,'        frappe.cache.hdel("bootinfo", user)\n'+key)
    compile(result,str(path),'exec')
    return result.encode()

if __name__=='__main__':
    assert __debug__ and sys.argv[1:] in (['stage'],['prod'],['check'])
    if sys.argv[1]=='prod':
        import subprocess
        gate='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
        subprocess.run(['/usr/bin/python3',gate,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
                        '--command-json',json.dumps(['/usr/bin/python3']+sys.argv)],check=True)
    stage=sys.argv[1]=='stage'
    root=Path('/opt/clubunio-erp-stage-264/public-app/clubunio_accounting' if stage else '/opt/clubunio-erp-master/frappe-app/clubunio_accounting')
    backup=root.parents[1]/'global-before' if stage else Path(__file__).resolve().parent/'global-before'
    policy=root/('stage_policy.py' if stage else 'policy.py')
    source=root.parents[1]/'before-global-erp.py' if stage else policy
    if stage and not source.exists():
        shutil.copy2(policy,source)
    changes={policy:candidate(source),root/'sso.py':login(root/'sso.py')}
    if sys.argv[1]=='check':
        sys.exit(0)
    backup.mkdir(mode=0o700)
    done=[]
    try:
        for path,data in changes.items():
            assert path.resolve()==path
            shutil.copy2(path,backup/path.name)
            temp=path.with_suffix('.next')
            assert not temp.exists()
            shutil.copy2(path,temp)
            temp.write_bytes(data)
            os.chown(temp,path.stat().st_uid,path.stat().st_gid)
            os.replace(temp,path)
            done.append(path)
            assert path.read_bytes()==data
    except BaseException:
        for path in done:
            shutil.copy2(backup/path.name,path)
        raise
