"""Private temporary outbox tests; never connects to ERP or sends messages."""
import importlib.util
import json
from pathlib import Path
import tempfile
import os
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

spec=importlib.util.spec_from_file_location('worker',Path(__file__).with_name('worker.py'))
w=importlib.util.module_from_spec(spec);spec.loader.exec_module(w)
with tempfile.TemporaryDirectory(prefix='clubunio-crm-test-')as directory:
    base=Path(directory);w.HOME=base/'runtime';w.HOME.mkdir();w.SPOOL=base/'spool';w.SPOOL.mkdir()
    key=os.urandom(32);(w.SPOOL/'key').write_bytes(key);(w.SPOOL/'enabled').touch()
    request='d'*64;data={'request_id':request};nonce=os.urandom(12)
    pending=w.SPOOL/(request+'.pending');pending.write_bytes(nonce+AESGCM(key).encrypt(nonce,json.dumps(data).encode(),b'clubunio-website-crm-v1'))
    def fail(data):raise RuntimeError('Simulated ERP outage')
    w.deliver=fail;w.main();assert pending.exists()
    meta=w.HOME/('retry-'+request+'.json');state=json.loads(meta.read_text());assert state['attempt']==1
    state['next']=0;meta.write_text(json.dumps(state))
    w.deliver=lambda data:{'lead':'SYNTHETIC-QA'}
    w.main();assert not pending.exists()and pending.with_suffix('.sent').exists()
    protected=base/'protected';protected.write_text('unchanged')
    (w.SPOOL/('e'*64+'.pending')).symlink_to(protected)
    w.main();assert protected.read_text()=='unchanged'
print(json.dumps({'retry_preserves_pending':True,'recovery_delivers_and_removes_payload':True,'symlink_ignored':True}))
