"""Export only to a local ignored file. Never print member values or decrypted AHV."""
import json, pathlib, subprocess

PHP = r'''<?php
$root='/home/runcloud/webapps/ClubUnioProd';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=Illuminate\Support\Facades\DB::connection('clubunio');
$who=$db->selectOne('select current_database() as db,current_user as role');
if($who->db!=='clubunio_prod'||$who->role!=='clubunio_prod_app')exit(2);
$tenant=App\ClubUnio\Models\Tenant::findOrFail(12);$actor=App\ClubUnio\Models\Account::findOrFail(106);
abort_unless($actor->hasUnrestrictedBackofficeAccess($tenant)&&app(App\ClubUnio\Services\MigrationReviewList::class)->allowed($actor,$tenant,'members'),403);
$rows=$db->table('clubunio.members')->where('tenant_id',12)->orderBy('id')->get();
$columns=['id','tenant_id','first_name','last_name','company','email','birth_date','street','house_number','postal_code','city','country_id','nationality_id','gender_id','phone_private','phone_business','mobile','pass_number','archived_at','exit_date','updated_at','sfv_person_id','js_number'];
$out=[];foreach($rows as$r){$v=array_intersect_key((array)$r,array_flip($columns));$v['ahv_present']=trim((string)$r->ahv_encrypted)!=='';$v['ahv_hash']=null;
if($v['ahv_present']){try{$v['ahv_hash']=hash('sha256',preg_replace('/\D/','',Illuminate\Support\Facades\Crypt::decryptString($r->ahv_encrypted)));}catch(Throwable $e){$v['ahv_unreadable']=true;}}
$v['row_version']=hash_hmac('sha256',json_encode((array)$r,JSON_THROW_ON_ERROR),(string)config('app.key'));$out[]=$v;}
echo json_encode(['target'=>'prod','tenant_id'=>12,'members'=>$out,'countries'=>$db->table('clubunio.countries')->where('tenant_id',12)->get(['id','name','code','iso3'])],JSON_THROW_ON_ERROR);
'''

def main():
    dest=pathlib.Path('storage/framework/testing/association-sync-20261202/private-members.json')
    dest.parent.mkdir(parents=True,exist_ok=True)
    result=subprocess.run(['ssh','-o','BatchMode=yes','root@vps.clubunio.com','runuser -u clubunio-prod -- /RunCloud/Packages/php83rc/bin/php'],input=PHP.encode('utf-8'),capture_output=True)
    if result.returncode:
        (dest.parent/'private-export-error.log').write_bytes(result.stdout+result.stderr)
        raise RuntimeError('Private export failed; diagnostic saved locally')
    data=json.loads(result.stdout);assert data['target']=='prod' and data['tenant_id']==12
    dest.write_bytes(result.stdout)
    print(json.dumps({'exported_members':len(data['members']),'personal_data_output':False}))

if __name__=='__main__':main()
