"""Prepare additive native messaging interlock source only; never send or modify configuration."""
import base64,hashlib,json,pathlib,shlex,subprocess,sys,tempfile
MODIFIED={'app/ClubUnio/Wallet/AppleWalletPush.php': [('    public function send(string $token, string $type): int\n    {', '    public function send(string $token, string $type): int\n    {\n        app(\\App\\ClubUnio\\Services\\MessageDeliveryGate::class)->assertAllowed();')], 'app/ClubUnio/Wallet/MemberWalletService.php': [('    public function refreshAndNotify(int $limit = 200): array\n    {', "    public function refreshAndNotify(int $limit = 200): array\n    {\n        if (! app(\\App\\ClubUnio\\Services\\MessageDeliveryGate::class)->allowed()) {\n            return ['refreshed' => 0, 'sent' => 0, 'failed' => 0, 'configured' => false, 'held' => true];\n        }")], 'app/ClubUnio/Services/SocialMetaTestPublisher.php': [('    {\n        $target = $this->target(', '    {\n        app(MessageDeliveryGate::class)->assertAllowed();\n        $target = $this->target('), ('    {\n        $origin ??= request()', '    {\n        if (! app(MessageDeliveryGate::class)->allowed()) return null;\n        $origin ??= request()'), ('    {\n        $api = ', '    {\n        app(MessageDeliveryGate::class)->assertAllowed();\n        $api = ')]}
NEW=['tools/message-delivery-native-qa.php']
MERGED=['app/ClubUnio/Assistant/AssistantBexioTransfer.php','app/ClubUnio/Services/BexioInvoiceVerification.php','tools/agent-billing-native-qa.php']

def main():
 env=sys.argv[1];assert env in ['dev','stage','prod'];dev=env=='dev'
 w=pathlib.Path('storage/framework/testing/message-delivery-direct-20261204');w.mkdir(parents=True,exist_ok=True)
 root='/var/www/svs-laravel/current'if dev else'/home/runcloud/webapps/ClubUnio'+env.capitalize();host='admin@svs-pi-server'if dev else'root@vps.clubunio.com'
 names=list(MODIFIED)+NEW+(MERGED if env=='prod'else[]);c="import pathlib,json,base64;r=pathlib.Path("+repr(root)+");names="+repr(names)+";print(json.dumps({n:base64.b64encode((r/n).read_bytes()).decode()if(r/n).exists()else None for n in names}))"
 r=subprocess.run(['ssh','-o','BatchMode=yes',host,('sudo -n 'if dev else'')+'python3 -c '+shlex.quote(c)],capture_output=True,check=True);native=json.loads(r.stdout);files={};before={}
 for n in names:
  raw=base64.b64decode(native[n])if native[n]is not None else None;before[n]=hashlib.sha256(raw).hexdigest()if raw is not None else None
  if n in MERGED:
   base=subprocess.check_output(['git','show','3c1f5ddf:'+n]).replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')
   new=subprocess.check_output(['git','show','ab72e4d0:'+n]).replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')
   with tempfile.TemporaryDirectory()as temp:
    paths=[pathlib.Path(temp)/x for x in ['native','base','feature']]
    for p,b in zip(paths,[raw.replace(b'\r\n',b'\n'),base,new]):p.write_bytes(b)
    merged=subprocess.run(['git','merge-file','--stdout',*map(str,paths)],capture_output=True)
    assert merged.returncode==0,'Native Bexio variant requires review: '+n
    content=merged.stdout.decode()
  elif n in NEW:
   expected=subprocess.check_output(['git','show','b383cf9f:'+n]).replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')
   assert raw.replace(b'\r\n',b'\n')==expected,'Unexpected existing QA source'
   content=pathlib.Path(n).read_text(encoding='utf-8')
  else:
   content=raw.decode().replace('\r\n','\n')
   for old,new in MODIFIED[n]:
    assert content.count(old)==1,'Native source mismatch: '+n
    content=content.replace(old,new,1)
  files[n]=base64.b64encode(content.replace('clubora.','clubunio.').encode()).decode()
 p=w/('release-'+env+'.json');p.write_text(json.dumps({'target':env,'before':before,'files':files,'source_commit':subprocess.check_output(['git','rev-parse','HEAD']).decode().strip()}));print(json.dumps({'target':env,'files':len(files),'sha256':hashlib.sha256(p.read_bytes()).hexdigest()}))
if __name__=='__main__':main()
