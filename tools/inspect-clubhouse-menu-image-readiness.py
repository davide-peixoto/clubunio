"""Read-only readiness flags, never print provider credentials or project IDs."""
import json,shlex,subprocess,sys
env=sys.argv[1];assert env in ['dev','stage','prod']
root='/var/www/svs-laravel/current' if env=='dev' else '/home/runcloud/webapps/ClubUnio'+env.capitalize()
php='php' if env=='dev' else '/RunCloud/Packages/php83rc/bin/php'
actor='www-data' if env=='dev' else 'clubunio-'+env
program=r'''require getcwd().'/vendor/autoload.php';$app=require getcwd().'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$t=App\ClubUnio\Models\Tenant::where('slug','sv-sissach')->sole();$s=app(App\ClubUnio\Services\TenantAiConfiguration::class)->summary($t);
echo json_encode(['global_enabled'=>(bool)config('clubunio-tenant-ai.enabled'),'key_present'=>$s['key_present'],'enabled'=>$s['enabled'],'privacy_reviewed'=>$s['privacy_reviewed'],'verified'=>$s['verified'],'monthly_limit_microusd'=>$s['monthly_limit_microusd']],JSON_THROW_ON_ERROR);'''
code='import subprocess;print(subprocess.check_output('+repr(['runuser','-u',actor,'--',php,'-r',program])+',cwd='+repr(root)+').decode())'
command=('sudo -n ' if env=='dev' else '')+'python3 -c '+shlex.quote(code)
host='admin@svs-pi-server' if env=='dev' else 'root@vps.clubunio.com'
result=json.loads(subprocess.check_output(['ssh','-o','BatchMode=yes',host,command]))
print(json.dumps({'target':env,**result}))
