#!/usr/bin/env python3
"""Read-only software/login acceptance. Never completes the company wizard."""
import http.cookiejar
import json
import os
from pathlib import Path
import ssl
import socket
import subprocess
import urllib.parse
import urllib.request
import urllib.error

def main():
    assert os.geteuid()==0
    os.umask(0o077)
    root=Path('/opt/clubunio-erpnext-prod')
    command=json.loads((root/'compose-command.json').read_text())
    def run(args):return subprocess.check_output(command+args,cwd=root,stderr=subprocess.DEVNULL).decode().strip()
    def value(doctype,field):
        return run(['exec','-T','backend','bench','--site','erp.clubunio.com','execute','frappe.db.get_single_value','--args',json.dumps([doctype,field])])
    versions=run(['exec','-T','backend','bench','version'])
    assert 'erpnext 16.62.0' in versions and 'frappe 16.62.1' in versions
    assert value('Website Settings','disable_signup')=='1'
    assert json.loads(run(['exec','-T','backend','bench','--site','erp.clubunio.com','execute','frappe.db.sql','--args',json.dumps(['SELECT COUNT(*) FROM `tabCompany`'])]))==[[0]]
    site=json.loads(run(['exec','-T','backend','cat','sites/erp.clubunio.com/site_config.json']))
    assert site.get('mute_emails') and site.get('pause_scheduler')
    host='erp.clubunio.com';origin='https://'+host
    try:
        urllib.request.urlopen(origin+'/api/resource/Lead',timeout=30)
        raise AssertionError('Anonymous lead access must be denied')
    except urllib.error.HTTPError as error:
        assert error.code in [401,403]
    jar=http.cookiejar.CookieJar();opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
    with opener.open(origin+'/login',timeout=30)as response:
        assert response.status==200 and b'login' in response.read().lower()
    private=json.loads((root/'credentials.json').read_text())
    request=urllib.request.Request(origin+'/api/method/login',data=urllib.parse.urlencode({'usr':private['user'],'pwd':private['password']}).encode())
    with opener.open(request,timeout=30)as response:
        assert response.status==200 and json.load(response)['message']=='Logged In'
    with opener.open(origin+'/api/method/frappe.auth.get_logged_user',timeout=30)as response:
        assert json.load(response)['message']=='Administrator'
    for resource in ['Lead','Opportunity','Quotation','Customer']:
        with opener.open(origin+'/api/resource/'+resource+'?limit_page_length=1',timeout=30)as response:
            assert response.status==200 and json.load(response)['data']==[]
    with socket.create_connection((host,443),timeout=10)as sock:
        with ssl.create_default_context().wrap_socket(sock,server_hostname=host)as tls:
            expiry=tls.getpeercert()['notAfter']
    proof={'software':'pass','versions':versions.splitlines(),'https_login':'pass','administrator_authentication':'pass','crm_resources':['Lead','Opportunity','Quotation','Customer'],'company_count':0,'signup_disabled':True,'mail_muted':True,'scheduler_paused':True,'certificate_expiry':expiry,'company_wizard_completed':False}
    (root/'acceptance.json').write_text(json.dumps(proof,indent=2));print(json.dumps(proof))
if __name__=='__main__':main()
