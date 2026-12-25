import json
import os
from pathlib import Path
import subprocess
import sys

home = Path(__file__).resolve().parent
gate = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
subprocess.run(['/usr/bin/python3', gate, 'authorize', '--ticket',
                os.environ['CLUBUNIO_SVS_RELEASE_TICKET'], '--command-json',
                json.dumps(['/usr/bin/python3'] + sys.argv)], check=True)
ddl = (home / 'live.sql').read_text().rstrip()
if not ddl.endswith('COMMIT;'):
    raise RuntimeError('Unexpected transaction boundary')
sql = ddl[:-7] + (home / 'acl.sql').read_text() + '\nCOMMIT;\n'
subprocess.run(['runuser', '-u', 'postgres', '--', 'psql', '-Xq', '-v',
                'ON_ERROR_STOP=1', '-d', 'clubunio_prod'], input=sql.encode(), check=True)
