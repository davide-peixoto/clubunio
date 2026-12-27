from pathlib import Path
import sys,json
env=sys.argv[1]
base=Path('/root/clubunio-releases/erp-owner-link-'+env+'-20261227-1')
assert env in ('stage','prod') and __debug__
exec((base/'build.py').read_text().split('for l,label')[0])
labels=json.loads(Path('labels.json').read_text())
for i,l in enumerate(('de','en')):
    add('lang/'+l+'/global_erp.php','lang/'+l+'/owner_desk.php',("<?php\nreturn [\n"+''.join("    '"+k+"'=>'"+a[i]+"',\n" for k,a in labels.items())+"];\n").encode())
add(c+'GlobalErp.php',c+'OwnerDesk.php',Path('GlobalErp.php').read_bytes())
add(v+'global-erp.blade.php',v+'erpnext.blade.php',Path('global.blade.php').read_bytes())
patch(c+'OwnerDesk.php',[('private const OWNER =','public const OWNER =')])
patch(v+'owner-desk.blade.php',[('</a>',"""</a>
<a @if($hero ?? false) class="secondary" @endif href="{{ route('clubunio.platform.erpnext',['global_erp'=>1]) }}">@svg('heroicon-o-building-office')<span>{{ __('global_erp.title') }}</span></a>""")])
key="        if ($request->query->has('owner_desk'))"
patch(c+'PlatformErpNextController.php',[(key,"        if ($request->query->has('global_erp')) return GlobalErp::index($request,$actor);\n"+key)])
from roles import roles
roles(env,app,add,c,v)
if env=='stage':
    key="        $account = DB::connection('clubunio')->table('clubunio.erp_access')"
    patch(c+'StageErpAuthorize.php',[(key,"        if ($support=GlobalErp::bridge($request,$tenant)) return $support;\n"+key)])
else:
    key="        $g=$db->selectOne('select account_id,revision,array_to_json(modules) as roles from clubunio.erp_session"
    patch(c+'ErpClubGateway.php',[(key,"        if ($support=GlobalErp::bridge($r,(int)$tenant)) return $support;\n"+key)])
from rate import rate
rate(app,env,add)
Path('manifest.json').write_text(json.dumps(manifest,indent=2))
Path('owner.py').write_bytes(owner.read_bytes())
print(env,len(manifest))
