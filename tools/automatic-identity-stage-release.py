"""Prepare reviewed automatic identity files for Stage only; no deployment here."""
import base64, hashlib, json, shlex, subprocess, tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
FILES = ['app/ClubUnio/Services/AutomaticClubIdentity.php','app/ClubUnio/Services/KeycloakSportRole.php',
         'app/ClubUnio/Mobile/MobileKeycloakRegistration.php','app/ClubUnio/Http/PlatformOidcController.php',
         'config/clubunio-verein-oidc.php','lang/de/identity_registration.php','lang/en/identity_registration.php']
NATIVE = {
    'app/ClubUnio/Mobile/MobileController.php': (
        'StageMobilePilot::allowsTenant($actor->username, $t->slug)',
        '(StageMobilePilot::allowsTenant($actor->username, $t->slug) || app(\\App\\ClubUnio\\Services\\AutomaticClubIdentity::class)->enabled($t))'),
    'app/ClubUnio/Services/ProfilePhotoService.php': (
        '\\App\\ClubUnio\\Mobile\\StageMobilePilot::allowsTenant($actor->username, $row->slug)',
        "(\\App\\ClubUnio\\Mobile\\StageMobilePilot::allowsTenant($actor->username, $row->slug) || in_array((int) $row->tenant_id, config('clubunio-verein-oidc.automatic_identity_tenant_ids', []), true))"),
}

def run(args, **kw):
    return subprocess.run(args, check=True, capture_output=True, **kw).stdout

def main():
    code = 'from pathlib import Path;import json,base64;r=Path("/home/runcloud/webapps/ClubUnioStage");print(json.dumps({n:base64.b64encode((r/n).read_bytes()).decode()if(r/n).is_file()else None for n in '+repr(FILES+list(NATIVE))+'}))'
    native = json.loads(run(['ssh','-T','-o','BatchMode=yes','root@vps.clubunio.com','python3 -c '+shlex.quote(code)]))
    payload = {'target':'stage','files':{},'before':{}}
    for name in FILES:
        old = base64.b64decode(native[name]) if native[name] is not None else None
        new = (ROOT/name).read_bytes().replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')
        base = subprocess.run(['git','show','HEAD:'+name],cwd=ROOT,capture_output=True)
        if base.returncode:
            assert old is None or old.replace(b'\r\n',b'\n') == new
            merged = new
        else:
            assert old is not None
            ancestor = base.stdout.replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')
            with tempfile.TemporaryDirectory() as tmp:
                paths = [Path(tmp)/x for x in ['native','base','candidate']]
                for path,data in zip(paths,[old.replace(b'\r\n',b'\n'),ancestor,new]): path.write_bytes(data)
                result = subprocess.run(['git','merge-file','--stdout',*map(str,paths)],capture_output=True)
                if result.returncode: raise RuntimeError('Explicit Stage merge required: '+name)
                merged = result.stdout
        payload['files'][name] = base64.b64encode(merged).decode()
        payload['before'][name] = hashlib.sha256(old).hexdigest() if old is not None else None
    # Native Stage-only pilot filters have no counterpart in the canonical app.
    # Expand only the explicit automatic-identity tenant allowlist, retaining the pilot.
    for name,(old_text,new_text) in NATIVE.items():
        old=base64.b64decode(native[name]);text=old.decode();assert text.count(old_text)==1
        if new_text not in text: text=text.replace(old_text,new_text)
        else: assert text.count(new_text)==1
        payload['files'][name]=base64.b64encode(text.encode()).decode()
        payload['before'][name]=hashlib.sha256(old).hexdigest()
    work = ROOT/'storage/framework/testing/automatic-identity-stage';work.mkdir(parents=True,exist_ok=True)
    path=work/'payload.json';path.write_text(json.dumps(payload))
    home='/root/clubunio-releases/automatic-identity-stage-20261208'
    run(['ssh','root@vps.clubunio.com','umask 077 && mkdir -p '+home])
    for local,remote in [(path,'payload.json'),(ROOT/'deploy/automatic-identity-stage/native-qa.php','qa.php'),(ROOT/'deploy/automatic-identity-stage/release.py','release.py')]:
        run(['scp','-q',str(local),'root@vps.clubunio.com:'+home+'/'+remote])
    print(json.dumps({'target':'stage','files':len(payload['files']),'payload_sha256':hashlib.sha256(path.read_bytes()).hexdigest(),'home':home}))

if __name__ == '__main__': main()
