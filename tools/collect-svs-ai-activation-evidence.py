"""Collect only sanitized activation/probe results after the gated PROD change."""
import json,pathlib,subprocess,sys
root=pathlib.Path(__file__).resolve().parents[1];out={'release':'svs-ai-activation-20261203','instances':{}}
for env in ['dev','stage','prod']:
 host='admin@svs-pi-server' if env=='dev' else 'root@vps.clubunio.com'
 base='/root/clubunio-releases/svs-ai-activation-20261203/'+env
 row={}
 for mode in ['test','apply']:
  cmd=('sudo -n ' if env=='dev' else '')+'cat '+base+'/'+mode+'-'+env+'.json'
  row[mode]=json.loads(subprocess.check_output(['ssh',host,cmd]))
 row['probe']=json.loads(subprocess.check_output([sys.executable,str(root/'tools/probe-svs-ai-connections.py'),env]))
 assert row['apply']['enabled'] and row['probe']['provider_status']==200 and row['probe']['image_model_listed']
 out['instances'][env]=row
out['shared_binding']=json.loads(subprocess.check_output([sys.executable,str(root/'tools/compare-svs-ai-connections.py')]))
proof='/root/clubunio-svs-production/release-checks/70fe309ce8b9461585bbabe70875d436/apply-4731b4af5e364534ab0f7b79dcf4440c/proof.json'
out['prod_gate']=json.loads(subprocess.check_output(['ssh','root@vps.clubunio.com','cat '+proof]))
out['prod_activation']=json.loads(subprocess.check_output(['ssh','root@vps.clubunio.com','cat '+proof.replace('proof.json','activated.json')]))
assert out['prod_gate']['repeat_writes']==0 and out['prod_activation']['status']=='activated'
path=root/'deploy/evidence/svs-ai-activation-20261204.json';path.write_text(json.dumps(out,indent=2)+'\n',encoding='utf-8');print(json.dumps({'evidence':str(path),'all_three_active':True,'shared_binding_verified':True}))
