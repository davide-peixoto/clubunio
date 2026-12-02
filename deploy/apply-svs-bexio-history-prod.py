"""Promote a complete native replay of captured Bexio GETs; never call provider writes."""
import hashlib,json,os,pathlib,subprocess,sys
H=pathlib.Path('/root/clubunio-releases/bexio-history-20261202')
def run(args,data=None):
    p=subprocess.run(args,input=data,capture_output=True)
    if p.returncode:
        (H/'apply-error-private.txt').write_bytes(p.stdout+p.stderr)
        raise RuntimeError('Historical invoice promotion stopped; private diagnostic retained')
    return p.stdout
def main():
    assert os.geteuid()==0;os.umask(0o077)
    run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],'--command-json',json.dumps(['/usr/bin/python3',*sys.argv])])
    result=json.loads((H/'copy-result.json').read_text())
    assert result['repeat_no_native_invoice_changes'] and result['provider_network_during_replay'] is False
    sql=(H/'live.sql').read_bytes();assert sql.startswith(b'BEGIN;') and sql.rstrip().endswith(b'COMMIT;')
    run(['runuser','-u','postgres','--','psql','-X','-q','-v','ON_ERROR_STOP=1','-d','clubunio_prod'],sql)
    evidence={'status':'applied','sql_sha256':hashlib.sha256(sql).hexdigest(),'new_rows':result['new_rows'],'totals':result['totals'],'attention':result['attention'],'provider_calls_during_promotion':0,'automatic_import_enabled':False}
    (H/'applied.json').write_text(json.dumps(evidence,indent=2));print(json.dumps(evidence))
if __name__=='__main__':main()
