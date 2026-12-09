"""Compare active shared-project bindings without printing keys, IDs or fingerprints."""
import json,shlex,subprocess
bindings=[]
for env in ['dev','stage','prod']:
 root='/var/www/svs-laravel/current' if env=='dev' else '/home/runcloud/webapps/ClubUnio'+env.capitalize()
 php=r'''require getcwd().'/vendor/autoload.php';$app=require getcwd().'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();$t=App\ClubUnio\Models\Tenant::where('slug','sv-sissach')->sole();$c=app(App\ClubUnio\Services\TenantAiConfiguration::class)->credentials($t);echo json_encode(['binding'=>hash('sha256',$c['project'].'|'.$c['key']),'budget'=>$c['limit']],JSON_THROW_ON_ERROR);'''
 args=['runuser','-u','www-data' if env=='dev' else 'clubunio-'+env,'--','php' if env=='dev' else '/RunCloud/Packages/php83rc/bin/php','-r',php]
 code='import subprocess,sys;r=subprocess.run('+repr(args)+',capture_output=True,cwd='+repr(root)+');sys.stdout.buffer.write(r.stdout if r.returncode==0 else b"{}");sys.exit(r.returncode)'
 host='admin@svs-pi-server' if env=='dev' else 'root@vps.clubunio.com'
 cmd=('sudo -n ' if env=='dev' else '')+'python3 -c '+shlex.quote(code)
 r=subprocess.run(['ssh','-o','BatchMode=yes',host,cmd],capture_output=True)
 if r.returncode:raise RuntimeError('Active connection not ready on '+env)
 bindings.append(json.loads(r.stdout))
assert len({b['binding'] for b in bindings})==1
assert all(b['budget']==30_000_000 for b in bindings)
print(json.dumps({'all_three_active':True,'same_project_and_key':True,'per_instance_budget_usd':30,'credentials_exposed':False}))
