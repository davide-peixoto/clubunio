"""Real PHP HTTP handler + encrypted queue, in a private temporary fixture only."""
import http.client
import json
import os
from pathlib import Path
import socket
import subprocess
import tempfile
import time
import urllib.parse
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

home=Path(__file__).resolve().parent
with tempfile.TemporaryDirectory(prefix='clubunio-form-qa-')as directory:
    base=Path(directory);spool=base/'spool';spool.mkdir();key=os.urandom(32)
    (spool/'key').write_bytes(key);(spool/'enabled').touch()
    source=(home/'clubunio-static-inquiry.php').read_text().replace('/var/lib/clubunio-website-crm',str(spool))
    # Test fixture only; the production artifact retains its exact existing CAPTCHA constants.
    source=source.replace('const CAPTCHA_REQUIRED = true;','const CAPTCHA_REQUIRED = false;')
    (base/'inquiry.php').write_text(source)
    (base/'website-crm.php').write_bytes((home/'WebsiteCrmOutbox.php').read_bytes())
    (base/'inquiry-options.php').write_bytes(Path('/home/runcloud/webapps/unio/inquiry-options.php').read_bytes())
    with socket.socket()as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
    log=(base/'http.log').open('wb')
    env={k:v for k,v in os.environ.items()if not k.startswith('CLUBUNIO_MARKETING_SMTP_')and k!='CLUBUNIO_MARKETING_MAIL_FROM'}
    server=subprocess.Popen(['/RunCloud/Packages/php83rc/bin/php','-S','127.0.0.1:'+str(port),'-t',str(base)],stdout=log,stderr=log,env=env)
    try:
        for i in range(50):
            try:
                with socket.create_connection(('127.0.0.1',port),timeout=1):break
            except OSError:time.sleep(.1)
        def submit(data,origin='https://clubunio.com'):
            connection=http.client.HTTPConnection('127.0.0.1',port,timeout=10)
            connection.request('POST','/inquiry.php',urllib.parse.urlencode(data,doseq=True),
                {'Content-Type':'application/x-www-form-urlencoded','Origin':origin})
            response=connection.getresponse();status=response.status;location=response.getheader('Location','');response.read();connection.close()
            assert status==303
            return location
        data={'locale':'de','club':'HTTP QA Club','name':'Synthetic QA Contact','email':'http-qa@example.invalid','kind':'both',
            'members':'123','message':'Unveränderter <Freitext>','request_id':'12345678-1234-1234-1234-123456789abc'}
        assert 'inquiry=success'in submit(data)
        assert 'inquiry=success'in submit(data)
        assert len(list(spool.glob('*.pending')))==1
        data.update(locale='en',request_id='12345678-1234-1234-1234-123456789abd')
        assert 'inquiry=success'in submit(data)
        assert 'inquiry=invalid'in submit({**data,'email':'invalid'})
        assert 'inquiry=invalid'in submit(data,'https://example.invalid')
        for file in spool.glob('*.pending'):
            raw=file.read_bytes();record=json.loads(AESGCM(key).decrypt(raw[:12],raw[12:],b'clubunio-website-crm-v1'))
            assert record['message']==data['message']and record['club']==data['club']
            assert b'http-qa@example.invalid'not in raw
    finally:server.terminate();server.wait(timeout=10);log.close()
print(json.dumps({'http_form_de_en':True,'duplicate_post_deduplicated':True,'invalid_email_and_origin_rejected':True,'php_python_aes_gcm_interoperability':True,'mail_sent':False,'production_captcha_bypassed':False}))
