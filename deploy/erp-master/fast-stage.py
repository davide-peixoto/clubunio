"""Disposable synthetic Stage only. No dependency on a populated site."""
import json, os, socket
from pathlib import Path
from worker import ROOT, operate
import sys

if socket.gethostname().split('.')[0]!='svs-pi-server':
    raise SystemExit('Stage required')
data=json.loads((ROOT/'stage-fixture.json').read_text())
data.update(site_uuid='8e732219-9b99-47b7-a8b3-a11f900ee61e',legal_name='Test Club Birch',language='en',company_abbr='TCBI')
os.environ['COMPOSE_PROFILES']='qa'
operate('stage',960127,json.dumps(data).encode(),Path('/opt/cu-master-qa'),sys.argv[1])
