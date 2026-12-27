"""Prepare exact file deltas using the previously reviewed deployment wrapper."""
import hashlib,json,sys,os
from pathlib import Path
os.umask(0o077)
env=sys.argv[1]
assert env in ('stage','prod') and __debug__
app=Path('/home/runcloud/webapps/ClubUnio'+env.title())
base=Path('/root/clubunio-releases/menu-'+env+'-5fa686232e6d41c9a7ca38b744c16b5d')
owner=base/'owner.py'
def sha(blob): return hashlib.sha256(blob).hexdigest()
assert sha(owner.read_bytes())==dict(stage='f95b9c4d7f2fdea8c20e733ff99bbbc8fbf7604caa87fb16eafb7cb9e4513b5f',prod='9977d8994a401acb6b06a8b4e211b1fced231d14fb7fb68a506380dd0f3b1d24')[env]
manifest={}
def add(name,template,blob):
    path=app/name
    assert not path.exists() or name==template
    f='candidate-'+str(len(manifest))
    Path(f).write_bytes(blob)
    manifest[name]=dict(before=sha(path.read_bytes()) if path.exists() else None,after=sha(blob),file=f,template=template)
def patch(name,changes):
    body=(app/name).read_text()
    for key,value in changes:
        assert body.count(key)==1,key
        body=body.replace(key,value)
    add(name,name,body.encode())
v='resources/views/clubunio/platform/'
c='app/ClubUnio/Http/'
for l,label in [('de','Mein ERPNext öffnen'),('en','Open my ERPNext')]:
    add('lang/'+l+'/owner_desk.php','lang/'+l+'/owner_erpnext.php',("<?php\nreturn ['open'=>'"+label+"'];\n").encode())
add(c+'OwnerDesk.php',c+'PlatformErpNextController.php',Path('OwnerDesk.php').read_bytes())
add(v+'owner-desk.blade.php',v+'erpnext.blade.php',Path('link.blade.php').read_bytes())
marker='        app(PlatformAdministrationService::class)->authorize($actor);'
patch(c+'PlatformErpNextController.php',[(marker,marker+"""
        if ($request->query->has('owner_desk')) {
            return OwnerDesk::open($request,$actor);
        }""")])
patch(v+'layout.blade.php',[('@foreach($navigation as [$route, $label, $icon, $active])',"""@foreach($navigation as [$route, $label, $icon, $active])
@if($route==='clubunio.platform.erpnext')
@include('clubunio.platform.owner-desk',['hero'=>false])
@endif""")])
patch(v+'erpnext.blade.php',[("{{ trans('owner_erpnext.intro') }}</p></div></div>","{{ trans('owner_erpnext.intro') }}</p></div>@include('clubunio.platform.owner-desk',['hero'=>true])</div>")])
Path('manifest.json').write_text(json.dumps(manifest,indent=2))
Path('owner.py').write_bytes(owner.read_bytes())
print(env,len(manifest))
