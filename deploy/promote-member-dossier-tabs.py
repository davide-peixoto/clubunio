"""Pinned, presentation-only Stage/PROD delta preserving native photo actions."""
import fcntl
import hashlib
import json
import os
import shutil
import socket
import subprocess
import sys
import time
from pathlib import Path

PATHS = {
    'public/css/svs.css': '7591f15a959ddd326d095a1e1db21f38b724a6d9b9fd3eb18115717ab0c390bc',
    'app/ClubUnio/Resources/MemberResource/Pages/ViewMember.php': 'd19e5316fca95d3f0ba374f4ef84cd7444e2b602d1747295c8a75263af0c3f1e',
    'app/Providers/Filament/ClubUnioPanelProvider.php': 'b74792739c77c4d02a9a59c74c27281b046b8eb6b41433997a4777d49aaaf148',
}
CSS = """/* Keep every dossier relation reachable without horizontal tab scrolling. */
.fi-main .cu-dossier-relations { min-width:0; max-width:100%; }
.fi-main .cu-dossier-relations > .fi-tabs { width:100%; flex-wrap:wrap; gap:4px; overflow:visible; justify-content:flex-start; }
.fi-main .cu-dossier-relations > .fi-tabs > .fi-tabs-item { min-width:0; max-width:100%; white-space:normal; text-align:start; }
.fi-main .cu-dossier-relations > .fi-tabs > .fi-tabs-item .fi-tabs-item-label { overflow-wrap:anywhere; }
"""


def sha(data):
    return hashlib.sha256(data).hexdigest()


def replace_once(text, old, new):
    assert text.count(old) == 1, 'Unexpected native anchor'
    return text.replace(old, new)


def main():
    assert len(sys.argv) == 3 and sys.argv[1] in ['stage', 'prod']
    assert sys.argv[2] in ['check', 'apply']
    assert os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com'
    env, mode = sys.argv[1:]
    root = Path('/home/runcloud/webapps/ClubUnio' + env.capitalize())
    assert root.resolve() == root and root.is_dir()
    assert not (root/'storage/framework/down').exists()
    php = '/RunCloud/Packages/php83rc/bin/php'
    os.umask(0o077)
    lock = Path('/var/lock/clubunio-dossier-tabs-' + env + '.lock').open('w')
    fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    original, candidate = {}, {}
    protected = ['.env', '.env.postgresql.local', 'bootstrap/cache/config.php', 'composer.lock']
    pins = {name: sha((root/name).read_bytes()) for name in protected}
    for name, expected in PATHS.items():
        path = root/name
        assert not path.is_symlink() and path.resolve().is_relative_to(root)
        original[name] = path.read_bytes()
        assert sha(original[name]) == expected, 'Concurrent/native source change: ' + name
        text = original[name].decode()
        if name.endswith('svs.css'):
            anchor = '.fi-btn { border-radius:5px; }\n'
            text = replace_once(text, anchor, anchor + CSS)
        elif name.endswith('ViewMember.php'):
            text = replace_once(text, 'use Filament\\Resources\\Pages\\ViewRecord;\n',
                                'use Filament\\Resources\\Pages\\ViewRecord;\nuse Filament\\Schemas\\Components\\Component;\n')
            text = replace_once(text, "        return 'Stammdaten';", "        return __('Stammdaten');")
            anchor = '    protected function getHeaderActions(): array\n'
            method = """    public function getRelationManagersContentComponent(): Component
    {
        return parent::getRelationManagersContentComponent()
            ->extraAttributes(['class' => 'cu-dossier-relations']);
    }

"""
            text = replace_once(text, anchor, method + anchor)
            assert text[text.index(anchor):] == original[name].decode()[original[name].decode().index(anchor):]
        else:
            text = replace_once(text, '/css/svs.css?v=language-header-v4', '/css/svs.css?v=dossier-tabs-v5')
        candidate[name] = text.encode()
    report = {'environment': env, 'mode': mode, 'files': 3, 'native_header_actions_preserved': True,
              'hashes': {name: sha(data) for name, data in candidate.items()}, 'ddl': 0}
    if mode == 'check':
        print(json.dumps(report))
        return
    home = Path('/root/clubunio-releases/dossier-tabs-' + env + '-20261202-' + str(time.time_ns()))
    home.mkdir(mode=0o700)
    acls = {}
    for name, data in candidate.items():
        before, after = home/'before'/name, home/'candidate'/name
        before.parent.mkdir(parents=True, exist_ok=True)
        after.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(root/name, before)
        after.write_bytes(data)
        acls[name] = subprocess.check_output(['getfacl', '-cp', str(root/name)])
        if name.endswith('.php'):
            subprocess.run([php, '-l', str(after)], check=True, capture_output=True)

    def put(name, data):
        path = root/name
        temp = path.with_name('.' + path.name + '.dossier-next')
        assert not temp.exists()
        shutil.copy2(path, temp)
        stat = path.stat()
        os.chown(temp, stat.st_uid, stat.st_gid)
        temp.write_bytes(data)
        os.replace(temp, path)

    installed = []
    try:
        for name in PATHS:
            assert sha((root/name).read_bytes()) == PATHS[name], 'Concurrent source change'
            put(name, candidate[name])
            installed.append(name)
            assert subprocess.check_output(['getfacl', '-cp', str(root/name)]) == acls[name], 'ACL changed'
        assert all(sha((root/name).read_bytes()) == pin for name, pin in pins.items()), 'Protected file changed'
        assert all(sha((root/name).read_bytes()) == sha(data) for name, data in candidate.items())
        report.update({'backup': str(home), 'protected_files_unchanged': True, 'acl_preserved': True,
                       'cache_or_pool_changes': False})
        (home/'installed.json').write_text(json.dumps(report, indent=2) + '\n')
        print(json.dumps(report))
    except BaseException:
        for name in reversed(installed):
            if sha((root/name).read_bytes()) == sha(candidate[name]):
                put(name, original[name])
        raise


if __name__ == '__main__':
    main()
