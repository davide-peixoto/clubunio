"""Preserve native PROD auth hardening while repairing mobile invitation coupling.

Input: reviewed before-images, not a wholesale replacement with repository files.
Output and exact before/after hashes must be sealed by the PROD release gate.
"""
import hashlib,json,subprocess
from pathlib import Path

def change(text,old,new):
    assert text.count(old)==1,old
    return text.replace(old,new)

def main():
    h=Path('C:/Users/Administrator/AppData/Local/Temp/clubunio-prod-mobile-login')
    names={'native-controller.php':'app/ClubUnio/Http/PlatformOidcController.php',
           'native-pairing.php':'app/ClubUnio/Http/KeycloakMobilePairingController.php',
           'native-assurance.php':'app/ClubUnio/Services/KeycloakMobileAssurance.php'}
    before={};after={}
    for source,target in names.items():
        raw=(h/source).read_bytes();before[target]=hashlib.sha256(raw).hexdigest();s=raw.decode()
        if source=='native-controller.php':
            s=change(s,"($config['subjects'] || ($club && $config['invites_enabled']))","($config['subjects'] || $club)")
            assert s.count("$config['mobile_enabled'] && $config['invites_enabled']")==3
            s=s.replace("$config['mobile_enabled'] && $config['invites_enabled']","$config['mobile_enabled']")
            s=change(s,"app(StrongLoginController::class)->validPair($request);\n            $pair = $request->only(['pair', 'confirmation']);",
                "$native = $request->routeIs('clubunio.verein.oidc.mobile.native');\n            if ($native) app(KeycloakMobilePairingController::class)->validPair($request, true);\n            else app(StrongLoginController::class)->validPair($request);\n            $pair = $request->only(['pair', 'confirmation']) + ['native' => $native];")
            s=change(s,"$linkedBefore = $id !== null || ($club && $config['invites_enabled']","$linkedBefore = $id !== null || ($club")
            s=change(s,"if ($club && $config['invites_enabled']) {","if ($club) {")
            s=change(s,"if ($id === null && !isset($config['tenant']) && !is_array($pending['pair'] ?? null)) {",
                "if ($id === null && $config['invites_enabled'] && !isset($config['tenant']) && !is_array($pending['pair'] ?? null)) {")
            s=change(s,"abort_unless($actor?->active && !$actor->api_only && $actor->tenants()->get()",
                "abort_unless($config['mobile_enabled'] && $actor?->active && !$actor->api_only && $actor->tenants()->get()")
        elif source=='native-assurance.php':
            s=change(s,"            && ($config['invites_enabled'] || !empty($config['subjects']))\n",'')
            s=change(s,"if ($subject === null && config('clubunio-verein-oidc.invites_enabled')) {","if ($subject === null) {")
        else:
            s=change(s,"config('clubunio-security.enabled') === true && KeycloakMobileAssurance::level() !== null",
                "config('clubunio-security.enabled') === true\n            && config('clubunio-verein-oidc.enabled') === true\n            && config('clubunio-verein-oidc.mobile_enabled') === true\n            && KeycloakMobileAssurance::level() !== null")
        data=s.encode();(h/'files'/target).write_bytes(data);after[target]=hashlib.sha256(data).hexdigest()
    (h/'manifest.json').write_text(json.dumps({'baseline':before,'files':after,
        'source_commit':subprocess.check_output(['git','rev-parse','HEAD'],text=True).strip()},indent=2))

if __name__=='__main__':main()
