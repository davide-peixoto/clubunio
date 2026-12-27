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
for l in ('de','en'):
    add('lang/'+l+'/erp_panel.php','lang/'+l+'/erp_master.php',Path(l+'.php').read_bytes())
add(c+'PlatformErp.php',c+'ErpMasterController.php',Path('PlatformErp.php').read_bytes())
for f in ['launch','quick','panel']:
    add(v+'erp-'+f+'.blade.php',v+'erp-master.blade.php',Path(f+'.blade.php').read_bytes())
marker='        abort_unless($state,403);'
patch(c+'ErpMasterController.php',[(marker,marker+"""
        if (!$request->isMethod('post') || PlatformErp::pilot((int)$id)
            || in_array($request->input('action'),['roles','launch'],true)) {
            return PlatformErp::handle($request,$tenant,$actor,$state);
        }""")])
patch(v+'erp-master.blade.php',[("<p>{{ __('erp_master.profile') }}</p>","@include('clubunio.platform.erp-panel')\n@if(!$pilot)\n<p>{{ __('erp_master.profile') }}</p>"),
    ("<p><strong>{{ __('erp_master.'.$state->phase) }}</strong></p>",''),
    ("<p>{{ __('erp_master.warning') }}</p>","@if(!$site)<p>{{ __('erp_master.warning') }}</p>@endif\n@endif"),
    ("@if($state->licensed","@if(!$pilot)\n@if($state->licensed"),("</section>","@endif\n</section>")])
patch(v+'index.blade.php',[('</article>',"@include('clubunio.platform.erp-quick',['club'=>$row])\n</article>")])
patch(v+'show.blade.php',[('<div data-platform-workspace>',"@include('clubunio.platform.erp-quick',['club'=>$tenant])\n<div data-platform-workspace>"),
    ("""<p><a href="{{ route('clubunio.platform.erp-master',$tenant->id) }}">{{ __('erp_master.title') }}</a></p>""",'')])
Path('manifest.json').write_text(json.dumps(manifest,indent=2))
source=owner.read_text()
if env=='prod':
    assert source.count('        smoke()\n    except')==1
    source=source.replace('        smoke()\n    except',"""        smoke()
        cron=Path('/etc/cron.d/clubunio-erp-status')
        if cron.exists() or cron.is_symlink():
            raise RuntimeError('Unexpected existing schedule')
        run('/usr/bin/python3','-B',HOME/'status.py')
        with cron.open('x') as f:
            f.write('17 * * * * root /usr/bin/python3 -B '+str(HOME/'status.py')+'\\n')
        cron.chmod(0o644)
    except""")
Path('owner.py').write_text(source)
print(env,len(manifest))
