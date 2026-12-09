"""Send the prepared DEV-only delta and retain its verified, nonpersonal receipt."""
import hashlib,json,pathlib,subprocess

def main():
    folder=pathlib.Path('storage/framework/testing/admission-20261203');manifest=folder/'source.json'
    payload=json.loads(manifest.read_text());assert payload['target']=='dev'
    for source,dest in [('deploy/admission-dev-source-20261203.py','/tmp/admission-dev-source-20261203.py'),(str(manifest),'/tmp/admission-dev-source-20261203.json')]:
        subprocess.run(['scp','-q',source,'admin@svs-pi-server:'+dest],capture_output=True,check=True)
    pin=hashlib.sha256(manifest.read_bytes()).hexdigest()
    result=subprocess.run(['ssh','-o','BatchMode=yes','admin@svs-pi-server','sudo -n python3 /tmp/admission-dev-source-20261203.py /tmp/admission-dev-source-20261203.json '+pin],capture_output=True)
    (folder/'source-receipt.log').write_bytes(result.stdout+result.stderr)
    if result.returncode:raise RuntimeError('DEV release rejected; private receipt retained')
    receipt=json.loads(result.stdout);assert receipt['qa']['failed'] is False and receipt['qa']['rollback'] and receipt['protected_unchanged']
    (folder/'source-receipt.json').write_text(json.dumps(receipt,indent=2))
    print(json.dumps(receipt))

if __name__=='__main__':main()
