"""Run the established transactional auth fixture with native idle-SSO assertions."""
import base64,json,subprocess,sys
from pathlib import Path

def main():
 env=sys.argv[1];assert env in ['dev','stage','prod']
 host='admin@svs-pi-server'if env=='dev'else'root@vps.clubunio.com';prefix='sudo -n 'if env=='dev'else''
 root='/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1'if env=='dev'else'/home/runcloud/webapps/ClubUnio'+env.capitalize()
 origin={'dev':'https://dev.clubunio.ch','stage':'https://stage.clubunio.com','prod':'https://app.clubunio.com'}[env]
 user='www-data'if env=='dev'else'clubunio-'+env;php='php'if env=='dev'else'/RunCloud/Packages/php83rc/bin/php'
 s=Path('tools/role-mfa-dev-qa.php').read_text().replace("$root = dirname(__DIR__);",'$root = '+repr(root)+';')
 s=s.replace("($argv[1] ?? '') !== 'dev'","($argv[1] ?? '') !== '"+env+"'").replace('clubunio_dev_app','clubunio_'+env+'_app').replace('clubunio_dev','clubunio_'+env).replace('https://dev.clubunio.ch',origin).replace("'dev.clubunio.ch'",repr(origin.split('://')[1])).replace("'environment' => 'dev'","'environment' => '"+env+"'")
 s=s.replace("config(['clubunio-role-mfa.enabled' => true]);", "config(['clubunio-role-mfa.enabled' => true, 'clubunio-web-sso.enabled' => false, 'clubunio-verein-oidc.enabled' => true, 'clubunio-verein-oidc.invites_enabled' => true, 'clubunio-verein-oidc.mobile_enabled' => true]);",1)
 marker="    $check(!KeycloakWebAssurance::acceptsClaims($actor, $claims, true), 'platform_always_strong');";assert s.count(marker)==1
 s=s.replace(marker,"""    config(['clubunio-web-sso.enabled' => true]);
    $old = clone $claims; $old->auth_time = time() - 7200;
    $check(KeycloakWebAssurance::acceptsClaims($actor, $old), 'active_sso_reuses_signed_identity');
    $idleProof = KeycloakWebAssurance::proof($actor, $old);
    $activeProof = array_replace($idleProof, ['issued_at' => time() - 7200, 'last_seen' => time() - 60]);
    $check(KeycloakWebAssurance::acceptsSession($actor, $activeProof), 'activity_survives_original_hour');
    $check(!KeycloakWebAssurance::acceptsSession($actor, array_replace($activeProof, ['last_seen' => time() - 3601])), 'one_hour_idle_rejected');
    $check(!KeycloakWebAssurance::acceptsClaims($actor, $old, true), 'old_single_factor_not_platform_mfa');
    $check(!KeycloakMobileAssurance::accepts($old, config('clubunio-verein-oidc.mobile_mfa_acr'), time()), 'mobile_freshness_unchanged');
    config(['clubunio-web-sso.enabled' => false]);
"""+marker)
 b=base64.b64encode(s.encode()).decode();code="from pathlib import Path;import base64,os,pwd;p=Path("+repr(root+'/storage/framework/testing/web-sso-20261202')+");p.mkdir(parents=True,exist_ok=True);u=pwd.getpwnam("+repr(user)+");os.chown(p,u.pw_uid,u.pw_gid);p.chmod(0o700);f=p/'qa.php';f.write_bytes(base64.b64decode("+repr(b)+"));os.chown(f,u.pw_uid,u.pw_gid);f.chmod(0o600)"
 subprocess.run(['ssh','-o','BatchMode=yes',host,prefix+'python3 -'],input=code.encode(),check=True)
 command=prefix+'runuser -u '+user+' -- '+php+' '+root+'/storage/framework/testing/web-sso-20261202/qa.php '+env
 data=json.loads(subprocess.check_output(['ssh','-o','BatchMode=yes',host,command]));assert data['checks']>=34 and data['database_rollback']
 out=Path('deploy/evidence/web-sso-20261202');out.mkdir(parents=True,exist_ok=True);(out/(env+'-native.json')).write_text(json.dumps(data,indent=2)+'\n')
 print(json.dumps({'environment':env,'checks':data['checks'],'rollback':data['database_rollback']}))
if __name__=='__main__':main()
