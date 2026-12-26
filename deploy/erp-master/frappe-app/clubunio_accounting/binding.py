import os
import re
import uuid

POOL = os.environ['CLUBUNIO_ERP_POOL']
if not re.fullmatch(r'cu-erp-(stage|prod)-[1-9][0-9]{0,15}',POOL):
    raise ValueError('Unexpected pool')
ENV, number = POOL.split('-')[2:]
TENANT = int(number)
SITE = f"club-{uuid.UUID(os.environ['CLUBUNIO_SITE_UUID']).hex}.erp-{ENV}.internal"
PUBLIC_HOST = f"erp-{number}" + ("-stage" if ENV=="stage" else "") + ".clubunio.com"
CLIENT = f"clubunio-erp-{ENV}-{number}"
ORIGIN = "https://stage.clubunio.com" if ENV=="stage" else "https://app.clubunio.com"
AUTHORIZATION_URL = f"{ORIGIN}/api/clubunio/erp-sites/{number}/authorize"
