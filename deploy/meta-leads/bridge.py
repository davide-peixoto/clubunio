"""Prepared Meta -> owner CRM bridge. Disabled until a gated deployment.

Graph access is GET-only, restricted to the reviewed ClubUnio page/form.
No public endpoint, ad writes, Conversions API, mail or newsletter subscription.
"""
import json
import os
from pathlib import Path
import re
import subprocess
import time
import urllib.error
import urllib.parse
import urllib.request

from cryptography.hazmat.primitives.ciphers.aead import AESGCM

from meta_model import BridgeError, require, request_id, validate_config, form_configs, normalise, PAGE, FORM, FORMS

ORIGIN = 'https://graph.facebook.com/v27.0/'
AAD = b'clubunio-meta-lead-v1'
BASE = Path('/opt/clubunio-meta-leads')
STATE = Path('/var/lib/clubunio-meta-leads')
MAX_RESPONSE = 2_000_000


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, request, fp, code, msg, headers, newurl):
        return None


class Graph:
    def __init__(self, token, open_url=None):
        require(isinstance(token, str) and 20 <= len(token) <= 4096 and not any(c.isspace() for c in token),
                'invalid_credentials')
        self.token = token
        self.open_url = open_url or urllib.request.build_opener(NoRedirect()).open

    def page(self, after=None, form_id=FORM):
        require(form_id in FORMS, 'unapproved_scope')
        query = {'fields': 'id,created_time,form_id,field_data', 'limit': '100'}
        if after is not None:
            require(isinstance(after, str) and 0 < len(after) <= 4096, 'invalid_cursor')
            query['after'] = after
        request = urllib.request.Request(ORIGIN + form_id + '/leads?' + urllib.parse.urlencode(query),
                                         headers={'Authorization': 'Bearer ' + self.token, 'Accept': 'application/json'},
                                         method='GET')
        try:
            with self.open_url(request, timeout=20) as response:
                raw = response.read(MAX_RESPONSE + 1)
            require(len(raw) <= MAX_RESPONSE, 'response_too_large')
            result = json.loads(raw)
        except urllib.error.HTTPError as error:
            code = 'access_denied' if error.code in (400, 401, 403) else 'rate_limit' if error.code == 429 else 'provider_unavailable'
            raise BridgeError(code) from None
        except (OSError, ValueError):
            raise BridgeError('provider_unavailable') from None
        require(isinstance(result, dict) and 'error' not in result, 'provider_error')
        rows = result.get('data')
        require(isinstance(rows, list) and len(rows) <= 100, 'invalid_response')
        paging = result.get('paging', {})
        require(isinstance(paging, dict), 'invalid_response')
        # Never follow Meta's next URL: it can contain credentials or another host.
        cursors = paging.get('cursors', {})
        require(isinstance(cursors, dict), 'invalid_response')
        after = cursors.get('after') if paging.get('next') else None
        require(not paging.get('next') or (isinstance(after, str) and 0 < len(after) <= 4096), 'invalid_cursor')
        return rows, after


def atomic(path, data):
    require(not path.is_symlink(), 'unsafe_state')
    temporary = path.with_name(path.name + '.' + os.urandom(8).hex() + '.tmp')
    fd = os.open(temporary, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
    try:
        with os.fdopen(fd, 'wb') as stream:
            stream.write(data)
            stream.flush()
            os.fsync(stream.fileno())
        os.replace(temporary, path)
        if os.name == 'posix':
            directory = os.open(path.parent, os.O_RDONLY | os.O_DIRECTORY)
            try:
                os.fsync(directory)
            finally:
                os.close(directory)
    finally:
        if temporary.exists():
            temporary.unlink()


class Queue:
    def __init__(self, directory, key):
        self.directory, self.key = Path(directory), key
        require(len(key) == 32, 'invalid_encryption_key')

    def store(self, record):
        require(isinstance(record, dict), 'invalid_record')
        identity = request_id(record.get('id'), record.get('form_id', FORM))
        pending = self.directory / (identity + '.pending')
        receipt = pending.with_suffix('.sent')
        require(not pending.is_symlink() and not receipt.is_symlink(), 'unsafe_state')
        if pending.exists() or receipt.exists():
            return False
        raw = json.dumps(record, ensure_ascii=False).encode()
        require(len(raw) <= 50_000, 'record_too_large')
        nonce = os.urandom(12)
        atomic(pending, nonce + AESGCM(self.key).encrypt(nonce, raw, AAD))
        return True

    def load(self, path):
        require(not path.is_symlink() and path.is_file() and path.stat().st_size <= 50_100, 'unsafe_state')
        raw = path.read_bytes()
        try:
            record = json.loads(AESGCM(self.key).decrypt(raw[:12], raw[12:], AAD))
        except Exception:
            raise BridgeError('unreadable_pending') from None
        require(request_id(record.get('id'), record.get('form_id', FORM)) == path.stem, 'invalid_pending_identity')
        return record

    def complete(self, path, result):
        require(isinstance(result, dict) and isinstance(result.get('lead'), str), 'invalid_crm_result')
        require(re.fullmatch(r'CRM-LEAD-[0-9]{4}-[0-9]{5,}', result['lead']) is not None, 'invalid_crm_result')
        # A lost response is retried safely using the CRM note's unique request ID.
        atomic(path.with_suffix('.sent'), json.dumps({'lead': result['lead'], 'delivered_at': int(time.time())}).encode())
        path.unlink()


def cycle(config, graph, queue, deliver, deadline=None):
    validate_config(config)
    deadline = deadline if deadline is not None else time.monotonic() + 150
    stats = dict(fetched=0, queued=0, delivered=0, duplicate=0, review=0, pending=0, errors=[])
    def process_pending():
        for pending in sorted(queue.directory.glob('*.pending'))[:100]:
            if time.monotonic() >= deadline:
                stats['errors'].append('time_budget')
                break
            try:
                payload = normalise(queue.load(pending), config)
                result = deliver(payload)
                queue.complete(pending, result)
                stats['duplicate' if result.get('duplicate') else 'delivered'] += 1
            except BridgeError as error:
                stats['review'] += 1
                stats['errors'].append(str(error))
            except Exception:
                stats['review'] += 1
                stats['errors'].append('crm_unavailable')
    process_pending()
    stats['forms'] = {}
    for form in form_configs(config):
        form_id = form['form_id']
        after, cursors = None, set()
        status = stats['forms'][form_id] = dict(fetched=0, complete=False, errors=[])
        try:
            for _ in range(10):
                require(time.monotonic() < deadline, 'time_budget')
                rows, after = graph.page(after, form_id=form_id)
                for record in rows:
                    require(isinstance(record, dict) and record.get('form_id', form_id) == form_id, 'unapproved_scope')
                    record = dict(record, form_id=form_id)
                    stats['fetched'] += 1
                    status['fetched'] += 1
                    stats['queued'] += int(queue.store(record))
                if not after:
                    status['complete'] = True
                    break
                require(after not in cursors, 'repeated_cursor')
                cursors.add(after)
            else:
                raise BridgeError('page_limit')
        except BridgeError as error:
            status['errors'].append(str(error))
            stats['errors'].append(str(error))
    process_pending()
    stats['pending'] = len(list(queue.directory.glob('*.pending')))
    stats['errors'] = sorted(set(stats['errors']))
    stats['checked_at'] = int(time.time())
    return stats


def native_delivery(payload):
    code = """import os,sys,json,frappe,types
p=json.load(sys.stdin)
model=types.ModuleType('meta_model');exec(p['model'],model.__dict__);sys.modules['meta_model']=model
os.chdir('/home/frappe/frappe-bench/sites');frappe.init(site='erp.clubunio.com');frappe.connect()
try:
 exec(p['source']);print('META_CRM_RESULT='+json.dumps(ingest(p['payload'],p['copy'])))
finally:frappe.db.rollback();frappe.destroy()
"""
    try:
        process = subprocess.run(['docker', 'exec', '-i', 'clubunio-erp-prod-backend-1',
                                  '/home/frappe/frappe-bench/env/bin/python', '-B', '-c', code],
                                 input=json.dumps({'payload': payload, 'model': (BASE / 'meta_model.py').read_text(), 'source': (BASE / 'intake.py').read_text(),
                                                   'copy': json.loads((BASE / 'copy.json').read_text())}).encode(),
                                 capture_output=True, timeout=45)
        require(process.returncode == 0, 'crm_unavailable')
        line = next(x for x in process.stdout.decode().splitlines() if x.startswith('META_CRM_RESULT='))
        return json.loads(line.split('=', 1)[1])
    except (OSError, subprocess.TimeoutExpired, ValueError, StopIteration):
        raise BridgeError('crm_unavailable') from None


def private_file(path):
    require(path.is_file() and not path.is_symlink(), 'private_file_missing')
    info = path.stat()
    require(info.st_uid == 0 and info.st_mode & 0o077 == 0, 'unsafe_private_file')
    return path.read_bytes()


def main():
    import fcntl
    require(os.geteuid() == 0 and BASE.is_dir() and STATE.is_dir(), 'installation_required')
    require(not BASE.is_symlink() and not STATE.is_symlink(), 'unsafe_state')
    os.umask(0o077)
    lock = (STATE / '.lock').open('a')
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except BlockingIOError:
        return
    try:
        config = json.loads(private_file(BASE / 'config.json'))
        require(config.get('enabled') is True, 'disabled')
        validate_config(config)
        credential = json.loads(private_file(BASE / 'credentials.json'))
        require(credential.get('page_id') == PAGE, 'unapproved_scope')
        graph = Graph(credential.get('page_access_token'))
        queue = Queue(STATE, private_file(BASE / 'queue.key'))
        result = cycle(config, graph, queue, native_delivery)
    except (BridgeError, ValueError) as error:
        result = {'checked_at': int(time.time()), 'errors': [str(error) if isinstance(error, BridgeError) else 'invalid_config']}
    except Exception:
        result = {'checked_at': int(time.time()), 'errors': ['unexpected_failure']}
    atomic(STATE / 'health.json', json.dumps(result).encode())
    print(json.dumps(result))
    return int(bool(result.get('errors')) or bool(result.get('pending')))


if __name__ == '__main__':
    raise SystemExit(main())
