"""Read-only native evidence: exact files, menu counts, sample isolation and public URLs."""
import json,pathlib,shlex,subprocess,sys
env=sys.argv[1];assert env in ['stage','prod'];images='--menu-images' in sys.argv
program=r'''require getcwd().'/vendor/autoload.php';$app=require getcwd().'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=Illuminate\Support\Facades\DB::connection('clubunio');$tenant=App\ClubUnio\Models\Tenant::where('slug','sv-sissach')->sole();
$menus=app(App\ClubUnio\Services\ClubhouseMenus::class);$s=app(App\ClubUnio\Services\ClubhouseSignage::class);$display=$s->display($tenant,now('Europe/Zurich')->toDateString());
echo json_encode(['database'=>$db->getDatabaseName(),'url'=>config('app.url'),'tenant_id'=>$tenant->id,
'menus'=>$menus->query($tenant)->count(),'demo_cards'=>$menus->query($tenant)->where('title_de','like','DEMO%')->count(),
'signage_items'=>array_sum(array_map(fn($s)=>count($s['items']),$display['sections'])),'sponsors'=>count($display['sponsors']),
'public_signage'=>app(App\ClubUnio\Services\PublicWebService::class)->enabled($tenant,'signage'),
'demo_image'=>is_file(getcwd().'/public/images/clubhouse/demo-bratwurst.png')],JSON_THROW_ON_ERROR);'''
code='''import pathlib,hashlib,json,subprocess
env=ENV
r=pathlib.Path('/home/runcloud/webapps/ClubUnio'+env.capitalize())
m=json.loads(pathlib.Path(HOME+'/payload-'+env+'.json').read_text())
native=json.loads(subprocess.check_output(['runuser','-u','clubunio-'+env,'--','/RunCloud/Packages/php83rc/bin/php','-r',PROGRAM],cwd=r))
native['file_mismatches']=[n for n,b in m['files'].items() if hashlib.sha256((r/n).read_bytes()).hexdigest()!=hashlib.sha256(__import__('base64').b64decode(b)).hexdigest()]
native['protected_mismatches']=[n for n,h in m['protected'].items() if hashlib.sha256((r/n).read_bytes()).hexdigest()!=h]
native['files_verified']=not native['file_mismatches']
native['configuration_preserved']=not native['protected_mismatches']
if env=='stage' and set(native['protected_mismatches'])=={'.env','bootstrap/cache/config.php'}:
 home=pathlib.Path('/root/clubunio-releases/role-mfa-stage-prod-20261203')
 proof_path=home/'complete-stage.json'
 if proof_path.is_file():
  proof=json.loads(proof_path.read_text());prior=json.loads((home/'payload-stage.json').read_text())
  native['separate_role_mfa_release_reviewed']=(proof.get('enabled') is True and proof.get('other_environment_bytes_preserved') is True
   and proof.get('other_cached_config_preserved') is True and all(prior['protected'][n]==m['protected'][n] for n in native['protected_mismatches'])
   and all((r/n).stat().st_mtime<=proof_path.stat().st_mtime for n in native['protected_mismatches']))
print(json.dumps(native))
'''.replace('ENV',repr(env)).replace('PROGRAM',repr(program)).replace('HOME',repr('/root/clubunio-releases/'+('clubhouse-menu-images-20261203' if images else 'clubhouse-signage-20261203')))
result=json.loads(subprocess.check_output(['ssh','-o','BatchMode=yes','root@vps.clubunio.com','python3 -c '+shlex.quote(code)]))
if not result['files_verified'] or not (result['configuration_preserved'] or result.get('separate_role_mfa_release_reviewed') is True):
    print(json.dumps(result));raise RuntimeError('Native state changed after promotion; inspect named differences')
if env=='prod':assert result['demo_cards']==0 and result['sponsors']==0 and not result['demo_image']
print(json.dumps(result))
