"""Stage-only roundtrip. Docker and encryption are real, Drive and CRM are synthetic."""
from pathlib import Path
import io
import json
import os
import tempfile
import tarfile
import datetime as dt
from unittest.mock import patch
import erp_offsite as e
import verify_offsite as v


def test():
    sites = {}
    for number in (253,264):
        container = f'clubunio-erp-stage-{number}-web-1'
        site = e.run('docker','exec',container,'env/bin/python','-c',
                     'from pathlib import Path;print(next(Path("sites").glob("*/site_config.json")).parent.name)').decode().strip()
        sites[site] = container
    e.check(len(sites)==2,'Expected two different Stage sites')
    with tempfile.TemporaryDirectory(dir='/dev/shm') as tmp:
        base = Path(tmp)
        key = os.urandom(32)
        (base/'erpnext-prod').mkdir()
        (base/'erpnext-prod/backup.key').write_bytes(key)
        crm = base/'website-crm'
        crm.mkdir()
        stream = io.BytesIO()
        with tarfile.open(fileobj=stream,mode='w:gz') as tar:
            for name in ('runtime','outbox'):
                tar.addfile(tarfile.TarInfo(name))
        nonce = os.urandom(12)
        data = nonce+e.AESGCM(key).encrypt(nonce,stream.getvalue(),e.CRM)
        now = dt.datetime.now(e.UTC)
        file = now.strftime(e.STAMP)+'.aesgcm'
        (crm/file).write_bytes(data)
        e.atomic(crm/'latest.json',dict(file=file,sha256=e.digest(data),bytes=len(data)))
        remote = {}

        def drive(op,*args):
            if op=='copyto':
                e.check(args[1] not in remote,'Overwrite')
                remote[args[1]]=Path(args[0]).read_bytes()
            elif op=='cat':
                return remote[args[0]]
            else:
                raise ValueError('Unexpected operation')

        with patch.object(e,'inventory',return_value=sites),patch.object(e,'BASE',base),patch.object(e,'drive',drive):
            e.snapshot(now)
            state = json.loads((base/'erp-crm-drive.json').read_text())
            v.verify(state,key,now)
            e.check(len(remote)==5,'Missing files')


if __name__=='__main__':
    test()
