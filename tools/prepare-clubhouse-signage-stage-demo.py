"""Export only the known synthetic DEV menus, then copy them privately for Stage."""
import hashlib,json,pathlib,subprocess
ROOT=pathlib.Path(__file__).resolve().parents[1]
php=r'''<?php
require '/var/www/svs-laravel/current/vendor/autoload.php';$app=require '/var/www/svs-laravel/current/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
abort_unless(Illuminate\Support\Facades\DB::connection('clubunio')->getDatabaseName()==='clubunio_dev',403);
$t=App\ClubUnio\Models\Tenant::whereKey(4)->where('slug','sv-sissach')->sole();$service=app(App\ClubUnio\Services\ClubhouseMenus::class);$out=[];
foreach($service->query($t)->whereIn('id',[21,22,23])->orderBy('id')->get() as $r){abort_unless(str_starts_with($r->title_de,'DEMO · '),409);$out[]=collect($service->row($r))->only(['id','title_de','title_en','body_de','body_en','valid_from','valid_until','channels','structured_content'])->all();}
abort_unless(count($out)===3,409);echo json_encode(['menus'=>$out,'settings'=>app(App\ClubUnio\Services\ClubhouseSignage::class)->settings($t)],JSON_THROW_ON_ERROR);
'''
def main():
    raw=subprocess.check_output(['ssh','-o','BatchMode=yes','admin@svs-pi-server','sudo -n -u www-data php'],input=php.encode())
    data=json.loads(raw);assert len(data['menus'])==3
    out=ROOT/'storage/app/private/clubhouse-signage-promotion/stage-demo.json';out.write_bytes(raw)
    dest='/root/clubunio-releases/clubhouse-signage-20261203/'
    for local,name in [(out,'stage-demo.json'),(ROOT/'tools/clubhouse-signage-stage-demo.php','stage-demo.php')]:subprocess.run(['scp','-q',str(local),'root@vps.clubunio.com:'+dest+name],check=True)
    print(json.dumps({'target':'stage','menus':3,'sha256':hashlib.sha256(raw).hexdigest(),'files_private':True}))
if __name__=='__main__':main()
