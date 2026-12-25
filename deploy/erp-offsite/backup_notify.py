"""Send fixed backup status categories to the single designated ClubUnio platform admin."""
import json
import os
import re
import subprocess
import time

import erp_offsite as erp

MAIL = r"""
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;
try {
    require 'vendor/autoload.php';
    $config = require 'bootstrap/cache/config.php';
    $settings = $config['mail']['mailers']['smtp'];
    $smtp = new EsmtpTransport($settings['host'], (int)$settings['port'], $settings['scheme'] === 'smtps');
    $smtp->setRequireTls(true);
    $smtp->setUsername($settings['username']);
    $smtp->setPassword($settings['password']);
    $payload = json_decode(stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
    $message = (new Email())->from($config['mail']['from']['address'])->to($payload['recipient'])
        ->subject($payload['subject'])->text($payload['body']);
    $smtp->send($message);
    echo 'accepted';
} catch (Throwable $e) {exit(1);}
"""
LABELS = {
    'de': ['ClubUnio · Datensicherung', 'Warnung', 'Wieder in Ordnung', 'Anmeldung am Borg-Sicherungsziel fehlgeschlagen', 'Sicherungsprüfung fehlgeschlagen'],
    'en': ['ClubUnio · Backups', 'Warning', 'Recovered', 'Borg backup destination login failed', 'Backup verification failed']
}


def notify(result, language='de'):
    codes = sorted(set(result['failed'] + ([] if result['legacy_borg_ok'] else ['legacy_borg'])))
    status = erp.BASE/'backup-notification.json'
    previous = json.loads(status.read_bytes()) if status.exists() else {'codes':[],'at':0}
    if codes == previous['codes'] and (not codes or time.time()-previous['at'] < 86400):
        return
    sql = """BEGIN READ ONLY;
        SELECT lower(a.username) FROM clubunio.platform_admins p
        JOIN clubunio.accounts a ON p.account_id=a.id
        WHERE p.active AND a.active AND NOT a.api_only;
        ROLLBACK;"""
    recipient = erp.run('runuser','-u','postgres','--','psql','-XqAt','-d','clubunio_prod','-c',sql).decode().strip()
    erp.check(re.fullmatch(r'[a-z0-9._+-]+@clubunio[.]com',recipient),'Unique admin address required')
    labels = LABELS[language]
    title = labels[0]+' · '+labels[1 if codes else 2]
    body = [labels[3] if code=='legacy_borg' else labels[4]+' ('+code+')' for code in codes]
    payload = dict(recipient=recipient,subject=title,body='\n'.join([title]+body))
    sender = subprocess.run(['runuser','-u','clubunio-prod','--','/RunCloud/Packages/php83rc/bin/php','-r',MAIL],
                            cwd='/home/runcloud/webapps/ClubUnioProd',input=json.dumps(payload).encode(),
                            capture_output=True,timeout=65)
    erp.check(sender.returncode==0 and sender.stdout==b'accepted','Backup alert was not accepted')
    erp.atomic(status,dict(codes=codes,at=time.time()))
    print('Backup notification accepted by SMTP')
