"""Synthetic broker/error pages inside the installed public Keycloak shell.
No account operations: POST is disabled; identities are example.invalid fixtures.
"""
import html,re,urllib.request
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer
from pathlib import Path
from urllib.parse import parse_qs,urlparse
ROOT=Path(__file__).resolve().parents[1]
CSS=ROOT/'deploy/keycloak/themes/clubunio-glass-dev/login/resources/css/clubunio-feedback-v1.css'
url='https://auth.clubunio.com/realms/clubunio/protocol/openid-connect/auth?client_id=clubunio-sv-sissach-dev&redirect_uri=https%3A%2F%2Finvalid.example.invalid&response_type=code'
try:r=urllib.request.urlopen(url)
except urllib.error.HTTPError as e:r=e
SHELL=r.read().decode().replace('="/resources/','="https://auth.clubunio.com/resources/')
COPY={
 'de':{'link':'Das Benutzerkonto existiert bereits.','review':'Benutzerkonto überprüfen','continue':'Zu einem bestehenden Benutzerkonto hinzufügen','duplicate':'Ein Benutzer mit dieser E-Mail-Adresse existiert bereits. Wie möchten Sie fortfahren?','email':'Google verknüpfen','warning':'Bestätigen Sie die Verknüpfung mit Ihrem bestehenden Konto.','instructions':'Eine E-Mail mit weiteren Anweisungen wurde an design@example.invalid versendet.','resend':'Keine E-Mail erhalten?','click':'Erneut senden','error':'Es ist ein Fehler aufgetreten.','detail':'Sie sind in dieser Sitzung bereits mit einem anderen Benutzer angemeldet. Bitte melden Sie sich zuerst ab.','other':'Einen anderen Weg versuchen'},
 'en':{'link':'Account already exists.','review':'Review account','continue':'Add to existing account','duplicate':'An account with this email address already exists. How would you like to continue?','email':'Link Google','warning':'Confirm linking with your existing account.','instructions':'An email with further instructions was sent to design@example.invalid.','resend':'Did not receive the email?','click':'Send again','error':'An error has occurred.','detail':'You are already signed in with a different user in this session. Please sign out first.','other':'Try another way'}
}
class Handler(BaseHTTPRequestHandler):
 def log_message(self,*args):pass
 def do_POST(self):self.send_error(405)
 def do_GET(self):
  if self.path=='/feedback.css':body=CSS.read_bytes();kind='text/css'
  else:
   q=parse_qs(urlparse(self.path).query);view=q.get('view',['link'])[0];lang=q.get('lang',['de'])[0];c=COPY[lang];assert view in ['link','email','error']
   alert=lambda severity,message:'<div class="pf-c-alert pf-m-inline pf-m-'+severity+'"><div class="pf-c-alert__icon"><span aria-hidden="true">!</span></div><span class="pf-c-alert__title kc-feedback-text">'+html.escape(message)+'</span></div>'
   if view=='link':content=alert('danger',c['duplicate'])+'<form id="kc-register-form" action="#" method="post"><div class="form-group"><button type="submit" class="pf-c-button btn-default pf-m-block btn-lg" id="updateProfile" name="submitAction" value="updateProfile">'+c['review']+'</button><button type="submit" class="pf-c-button btn-default pf-m-block btn-lg" id="linkAccount" name="submitAction" value="linkAccount">'+c['continue']+'</button></div></form>'
   elif view=='email':content=alert('warning',c['warning'])+'<p id="instruction1" class="instruction">'+c['instructions']+'</p><p id="instruction2" class="instruction">'+c['resend']+' <a href="#">'+c['click']+'</a></p><p class="instruction"><a href="#">'+c['other']+'</a></p>'
   else:content='<div id="kc-error-message"><p class="instruction">'+c['detail']+'</p></div>'
   page=re.sub(r'<div id="kc-error-message">.*?</div>',lambda m:content,SHELL,flags=re.S)
   page=re.sub(r'(<h1[^>]*id="kc-page-title"[^>]*>).*?(</h1>)',lambda m:m[1]+c[view]+m[2],page,flags=re.S)
   if q.get('brand')==['clubunio']:
    page=re.sub(r'<link[^>]+href="[^"]+/sv-sissach-glass\.css"[^>]*>', '', page)
    page=page.replace('/login/sv-sissach-glass-dev/','/login/clubunio-glass-dev/').replace('SV SISSACH','ClubUnio')
   page=page.replace('</head>','<link rel="stylesheet" href="/feedback.css"></head>').replace('<html class="login-pf"','<html lang="'+lang+'" class="login-pf"')
   body=page.encode();kind='text/html; charset=utf-8'
  self.send_response(200);self.send_header('Content-Type',kind);self.send_header('Cache-Control','no-store');self.end_headers();self.wfile.write(body)
if __name__=='__main__':
 print('Feedback fixture: http://127.0.0.1:8826',flush=True);ThreadingHTTPServer(('127.0.0.1',8826),Handler).serve_forever()
