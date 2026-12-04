"""Prepare additive native messaging interlock source only; never send or modify configuration."""
import base64,hashlib,json,pathlib,shlex,subprocess,sys
MODIFIED={
 'app/Providers/AppServiceProvider.php':[("        Event::listen(MessageSending::class, TestMailGuard::class);", "        Event::listen(MessageSending::class, \\App\\ClubUnio\\Services\\MessageDeliveryGate::class);\n        Event::listen(\\Illuminate\\Notifications\\Events\\NotificationSending::class, [\\App\\ClubUnio\\Services\\MessageDeliveryGate::class, 'handleNotification']);")],
 'app/ClubUnio/Services/TestOutboxDispatcher.php':[("        $result = ['accepted' => 0, 'failed' => 0];", "        $result = ['accepted' => 0, 'failed' => 0];\n        if (! app(MessageDeliveryGate::class)->allowed()) return $result;")],
 'app/ClubUnio/Services/CampaignMailQueue.php':[("    public function enabled(): bool\n    {", "    public function enabled(): bool\n    {\n        if (! app(MessageDeliveryGate::class)->allowed()) return false;")],
 'app/ClubUnio/Mobile/MobilePushReady.php':[("        $request ??= request();", "        if (! app(\\App\\ClubUnio\\Services\\MessageDeliveryGate::class)->allowed()) return false;\n        $request ??= request();")],
 'app/ClubUnio/Mobile/MobilePushFcm.php':[("        $project = $serverApp['project_id'] ?? '';", "        if (! app(\\App\\ClubUnio\\Services\\MessageDeliveryGate::class)->allowed()) return ['state' => 'attention', 'code' => 'prelaunch_held'];\n        $project = $serverApp['project_id'] ?? '';")],
 'app/ClubUnio/Mobile/MobilePushOutbox.php':[("    public function deliverOne(?string $onlyId = null): bool\n    {", "    public function deliverOne(?string $onlyId = null): bool\n    {\n        if (! app(\\App\\ClubUnio\\Services\\MessageDeliveryGate::class)->allowed()) return false;")],
 'app/ClubUnio/Services/KeycloakMigrationGateway.php':[],
}
NEW=['app/ClubUnio/Services/MessageDeliveryGate.php','config/clubunio-message-delivery.php','lang/de/message_delivery.php','lang/en/message_delivery.php','tools/message-delivery-native-qa.php']
def main():
 env=sys.argv[1];assert env in ['dev','stage','prod'];dev=env=='dev'
 w=pathlib.Path('storage/framework/testing/message-delivery-20261204');w.mkdir(parents=True,exist_ok=True)
 root='/var/www/svs-laravel/current'if dev else'/home/runcloud/webapps/ClubUnio'+env.capitalize();host='admin@svs-pi-server'if dev else'root@vps.clubunio.com'
 names=list(MODIFIED)+NEW;c="import pathlib,json,base64;r=pathlib.Path("+repr(root)+");names="+repr(names)+";print(json.dumps({n:base64.b64encode((r/n).read_bytes()).decode()if(r/n).exists()else None for n in names}))"
 r=subprocess.run(['ssh','-o','BatchMode=yes',host,('sudo -n 'if dev else'')+'python3 -c '+shlex.quote(c)],capture_output=True,check=True);native=json.loads(r.stdout);files={};before={}
 for n in names:
  raw=base64.b64decode(native[n])if native[n]is not None else None;before[n]=hashlib.sha256(raw).hexdigest()if raw is not None else None
  if n in NEW:assert raw is None,'Existing new source: '+n;content=pathlib.Path(n).read_text(encoding='utf-8')
  else:
   content=raw.decode().replace('\r\n','\n')
   if n.endswith('/KeycloakMigrationGateway.php'):
    for needle in ['    public function inviteApplicant(string $subject, string $email, string $locale): void\n    {','    public function invite(string $subject, string $email, array $names = []): void\n    {']:
     if needle in content:assert content.count(needle)==1;content=content.replace(needle,needle+'\n        app(MessageDeliveryGate::class)->assertAllowed();',1)
    assert 'app(MessageDeliveryGate::class)->assertAllowed();'in content
   else:
    for old,new in MODIFIED[n]:assert content.count(old)==1,'Native source mismatch: '+n;content=content.replace(old,new,1)
  files[n]=base64.b64encode(content.replace('clubora.','clubunio.').encode()).decode()
 p=w/('release-'+env+'.json');p.write_text(json.dumps({'target':env,'before':before,'files':files,'source_commit':subprocess.check_output(['git','rev-parse','HEAD']).decode().strip()}));print(json.dumps({'target':env,'files':len(files),'sha256':hashlib.sha256(p.read_bytes()).hexdigest()}))
if __name__=='__main__':main()
