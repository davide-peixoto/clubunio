"""Read-only credential probe. Never emit secrets, project identifiers or response bodies."""
import json,shlex,subprocess,sys
env=sys.argv[1];assert env in ['dev','stage','prod']
root='/var/www/svs-laravel/current' if env=='dev' else '/home/runcloud/webapps/ClubUnio'+env.capitalize()
program=r'''require getcwd().'/vendor/autoload.php';$app=require getcwd().'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$t=App\ClubUnio\Models\Tenant::where('slug','sv-sissach')->sole();$ai=app(App\ClubUnio\Services\TenantAiConfiguration::class);$s=$ai->summary($t);$s['project_present']=!empty($s['project_id']);unset($s['project_id']);
try{$c=$ai->credentials($t,false);$r=Illuminate\Support\Facades\Http::withToken($c['key'])->withHeaders(['OpenAI-Project'=>$c['project']])->acceptJson()->connectTimeout(5)->timeout(20)->withoutRedirecting()->get('https://api.openai.com/v1/models');$s['provider_status']=$r->status();$s['valid_models']=$r->successful()&&is_array($r->json('data'));$s['image_model_listed']=collect($r->json('data')??[])->contains('id',App\ClubUnio\Services\ClubhouseMenuImages::MODEL);}catch(Throwable $e){$s['probe_failed']=true;$s['exception_class']=get_class($e);}
if(isset($r)){$code=$r->json('error.code');$s['provider_error_code']=is_string($code)&&preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$code)?$code:null;}
echo json_encode($s,JSON_THROW_ON_ERROR);'''
args=['runuser','-u','www-data' if env=='dev' else 'clubunio-'+env,'--','php' if env=='dev' else '/RunCloud/Packages/php83rc/bin/php','-r',program]
code='import subprocess;print(subprocess.check_output('+repr(args)+',cwd='+repr(root)+').decode())'
host='admin@svs-pi-server' if env=='dev' else 'root@vps.clubunio.com'
cmd=('sudo -n ' if env=='dev' else '')+'python3 -c '+shlex.quote(code)
result=json.loads(subprocess.check_output(['ssh','-o','BatchMode=yes',host,cmd]));print(json.dumps({'target':env,**result}))
