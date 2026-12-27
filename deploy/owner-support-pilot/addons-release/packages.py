"""Fetch the previously released packages from the private deployment host and check exact bytes."""
import base64
import hashlib
import json
import subprocess

HASHES = {
    'clubunio-embed-wordpress.zip':'63820d6d248003725751f8ecd5e9074b176ca128f7f295115c489478701b20b6',
    'mod_clubunio_embed.zip':'29d211ad07d43c2c2f7d4736d667ddce12db3acd30a928acacef8cd189649eb0',
    'clubunio_embed.zip':'37994320817e0c31ae80979ab5a8adca966b86650118843899d22bec20e03a86',
}


def packages():
    script = """from pathlib import Path
import base64,json
root=Path('/home/runcloud/webapps/ClubUnioProd')
src=root/'public/downloads/clubunio'
if not src.exists(): src=root/'resources'
print(json.dumps({key:base64.b64encode((src/key).read_bytes()).decode() for key in %r}))
""" % list(HASHES)
    result = subprocess.check_output(['ssh','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes',
                                      'root@vps.clubunio.com','python3 -'],input=script.encode())
    data = {key:base64.b64decode(value,validate=True) for key,value in json.loads(result).items()}
    if {key:hashlib.sha256(raw).hexdigest() for key,raw in data.items()} != HASHES:
        raise ValueError('Unexpected CMS archives')
    return {'resources/'+key:raw for key,raw in data.items()}
