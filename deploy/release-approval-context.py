"""Pinned presentation-only approval release; preserve native config and ownership."""
import hashlib
import io
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tarfile
import time

PATHS = ['app/ClubUnio/Services/ApprovalQueue.php', 'public/css/clubunio-workflows.css',
         'resources/views/clubunio/workspace/approvals.blade.php', 'resources/views/clubunio/workspace/approval-entry.blade.php',
         'resources/views/clubunio/workspace/tools.blade.php', 'lang/de/workspace.php', 'lang/en/workspace.php']
LANG_KEYS = ['person','team','season','created_by','created_at','end','not_recorded','review_entry','no_active_lines']
FOLLOWUP_BASE = {'app/ClubUnio/Services/ApprovalQueue.php': 'f524dfa9a139cae619786fbd5205103c651071242454af62345c3775c4862918'}
def sha(data): return hashlib.sha256(data).hexdigest() if data is not None else None

def package(destination):
    root = Path(__file__).resolve().parent.parent
    entries, manifest = {}, {}
    for name in PATHS:
        old = subprocess.run(['git', 'show', 'HEAD:' + name], cwd=root, capture_output=True)
        before = old.stdout.decode().replace('\r\n','\n').replace('clubora.', 'clubunio.').encode() if old.returncode == 0 else None
        data = (root/name).read_text(encoding='utf-8').replace('clubora.', 'clubunio.').encode()
        if name.startswith('lang/'):
            values = json.loads(subprocess.check_output(['php','-r','echo json_encode(require $argv[1], JSON_THROW_ON_ERROR);',str(root/name)]))
            data = json.dumps({key: values[key] for key in LANG_KEYS},ensure_ascii=False).encode()
        entries[name] = data; manifest[name] = {'before': sha(before), 'after': sha(data)}
    entries['manifest.json'] = json.dumps(manifest).encode()
    assert not destination.exists()
    with tarfile.open(destination, 'w') as archive:
        for name, data in entries.items():
            info = tarfile.TarInfo(name); info.size = len(data); info.mode = 0o600
            archive.addfile(info, io.BytesIO(data))
    print(json.dumps({'files': len(PATHS), 'baseline': manifest}))

def install(target, mode, payload):
    import fcntl
    assert os.geteuid() == 0 and target in ['dev','stage','prod'] and mode in ['check','apply']
    root = (Path('/var/www/svs-laravel/current') if target == 'dev' else Path('/home/runcloud/webapps/ClubUnio' + target.capitalize())).resolve()
    assert (root.is_relative_to('/var/www/svs-laravel/releases') if target == 'dev' else root == Path('/home/runcloud/webapps/ClubUnio' + target.capitalize()))
    assert not (root/'storage/framework/down').exists()
    os.umask(0o077)
    lock = Path('/var/lock/clubunio-approval-context-' + target + '.lock').open('w'); fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    with tarfile.open(payload) as archive:
        manifest = json.load(archive.extractfile('manifest.json')); assert set(manifest) == set(PATHS)
        entries = {name: archive.extractfile(name).read() for name in PATHS}
    protected = {name: sha((root/name).read_bytes()) for name in ['.env','.env.postgresql.local','bootstrap/cache/config.php','composer.lock'] if (root/name).exists()}
    before = {}
    php = '/usr/bin/php' if target == 'dev' else '/RunCloud/Packages/php83rc/bin/php'
    def attributes(path):
        stat = path.stat()
        return (stat.st_uid, stat.st_gid, stat.st_mode, {key: os.getxattr(path,key) for key in os.listxattr(path)})
    for name in PATHS:
        path = root/name; assert not path.is_symlink() and path.resolve().is_relative_to(root)
        before[name] = path.read_bytes() if path.exists() else None
        assert sha(entries[name]) == manifest[name]['after']
        if name.startswith('lang/'):
            patch = json.loads(entries[name]); assert set(patch) == set(LANG_KEYS)
            existing = json.loads(subprocess.check_output([php,'-r','echo json_encode(require $argv[1], JSON_THROW_ON_ERROR);',str(path)]))
            assert all(key not in existing or existing[key] == value for key,value in patch.items()), 'Translation conflict'
            def literal(value): return "'" + value.replace('\\','\\\\').replace("'","\\'") + "'"
            addition = ''.join('    '+literal(key)+'=>'+literal(value)+',\n' for key,value in patch.items() if key not in existing)
            text = before[name].decode(); assert text.count('return [') == 1
            entries[name] = text.replace('return [','return [\n'+addition,1).encode() if addition else before[name]
        else:
            allowed = [manifest[name]['before'], manifest[name]['after']] + ([FOLLOWUP_BASE[name]] if name in FOLLOWUP_BASE else [])
            assert sha(before[name]) in allowed, 'Native/concurrent difference: ' + name
    report = {'target': target,'mode': mode,'files': len(PATHS),'data_changes': 0,'hashes': {name: sha(data) for name,data in entries.items()}}
    if mode == 'check': print(json.dumps(report)); return
    backup = (Path('/var/backups') if target == 'dev' else Path('/root/clubunio-releases'))/('approval-context-' + target + '-20261202-' + str(time.time_ns()))
    backup.mkdir(mode=0o700); owners = {}
    for name in PATHS:
        old, new = backup/'before'/name, backup/'candidate'/name
        old.parent.mkdir(parents=True,exist_ok=True); new.parent.mkdir(parents=True,exist_ok=True)
        if before[name] is not None: shutil.copy2(root/name,old)
        new.write_bytes(entries[name])
        template = root/name if before[name] is not None else root/'resources/views/clubunio/workspace/approvals.blade.php'
        owners[name] = attributes(template)
        if name.endswith('.php') and not name.endswith('.blade.php'): subprocess.run([php,'-l',str(new)],check=True,capture_output=True)
    def put(name,data):
        path = root/name; temp = path.with_name('.'+path.name+'.approval-next'); assert not temp.exists()
        template = path if path.exists() else root/'resources/views/clubunio/workspace/approvals.blade.php'
        shutil.copy2(template,temp); stat = template.stat(); os.chown(temp,stat.st_uid,stat.st_gid)
        temp.write_bytes(data); os.replace(temp,path)
    installed = []
    try:
        for name in PATHS:
            path = root/name; assert (path.read_bytes() if path.exists() else None) == before[name]
            put(name,entries[name]); installed.append(name); assert attributes(path) == owners[name]
        assert all(sha((root/name).read_bytes()) == value for name,value in protected.items())
        report.update({'backup':str(backup),'protected_files_unchanged':True,'acl_preserved':True})
        (backup/'installed.json').write_text(json.dumps(report,indent=2)+'\n'); print(json.dumps(report))
    except BaseException:
        for name in reversed(installed):
            if (root/name).read_bytes() != entries[name]: continue
            if before[name] is None: (root/name).unlink()
            else: put(name,before[name])
        raise

if __name__ == '__main__':
    if sys.argv[1] == 'package': package(Path(sys.argv[2]))
    else: install(*sys.argv[1:])
