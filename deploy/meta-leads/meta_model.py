"""Shared, pure validation and DE/EN notes; no network or database access."""
import datetime as dt
import hashlib
import html
import json
import re

PAGE = '1519240217937708'
FORM = '1172330568829986'


class BridgeError(Exception):
    """Only fixed, non-personal diagnostic codes may leave this module."""


def require(ok, code):
    if not ok:
        raise BridgeError(code)


def valid_id(value):
    return isinstance(value, str) and re.fullmatch(r'[0-9]{1,64}', value) is not None


def request_id(meta_id):
    require(valid_id(meta_id), 'invalid_lead_id')
    return hashlib.sha256(('meta:' + PAGE + ':' + FORM + ':' + meta_id).encode()).hexdigest()


def validate_config(config):
    require(config.get('page_id') == PAGE and config.get('form_id') == FORM, 'unapproved_scope')
    require(config.get('locale') in ('de', 'en'), 'invalid_locale')
    mapping = config.get('fields', {})
    require(set(mapping) == {'name', 'email', 'club', 'role', 'phone'}, 'invalid_mapping')
    require(all(isinstance(v, str) and 0 < len(v) <= 200 for v in mapping.values()), 'invalid_mapping')
    require(len(set(mapping.values())) == len(mapping), 'ambiguous_mapping')
    require(not any('REPLACE_' in v for v in mapping.values()), 'mapping_not_verified')


def text(value, maximum, required=False):
    require(isinstance(value, str) and len(value) <= maximum and '\x00' not in value, 'invalid_field')
    require(not required or bool(value.strip()), 'missing_required_field')
    return value


def normalise(record, config):
    validate_config(config)
    require(isinstance(record, dict), 'invalid_record')
    identity = request_id(record.get('id'))
    require(record.get('form_id', FORM) == FORM, 'unapproved_scope')
    submitted = text(record.get('created_time'), 50, True)
    try:
        stamp = dt.datetime.fromisoformat(submitted.replace('Z', '+00:00'))
    except ValueError:
        raise BridgeError('invalid_timestamp') from None
    require(stamp.tzinfo is not None, 'invalid_timestamp')
    rows = record.get('field_data')
    require(isinstance(rows, list) and 1 <= len(rows) <= 50, 'invalid_field_data')
    fields = {}
    for row in rows:
        require(isinstance(row, dict), 'invalid_field_data')
        name = text(row.get('name'), 200, True)
        require(name not in fields, 'ambiguous_field')
        values = row.get('values')
        require(isinstance(values, list) and len(values) <= 30, 'invalid_field_data')
        fields[name] = [text(v, 4000) for v in values]
    require(len(json.dumps(fields, ensure_ascii=False).encode()) <= 30_000, 'record_too_large')
    def single(key, limit, required=False):
        values = fields.get(config['fields'][key], [])
        require(len(values) <= 1, 'ambiguous_field')
        return text(values[0] if values else '', limit, required)
    email = single('email', 140, True).strip().lower()
    require(re.fullmatch(r'[^\s@<>]+@[^\s@<>]+\.[^\s@<>]+', email) is not None, 'invalid_email')
    return dict(request_id=identity, meta_id=record['id'], page_id=PAGE, form_id=FORM,
                locale=config['locale'], submitted_at=stamp.astimezone(dt.timezone.utc).isoformat(),
                name=single('name', 140, True), email=email, club=single('club', 140, True),
                role=single('role', 4000), phone=single('phone', 140), fields=fields)


def note(payload, copy):
    labels = copy[payload['locale']]
    lines = [labels['intro'], labels['source'] + ': Meta Lead Ads',
             labels['page'] + ': ' + payload['page_id'], labels['form'] + ': ' + payload['form_id'],
             labels['lead'] + ': ' + payload['meta_id'], labels['date'] + ': ' + payload['submitted_at'],
             labels['answers']]
    lines += [key + ': ' + ', '.join(values) for key, values in payload['fields'].items()]
    lines.append(labels['purpose'])
    return '<p>' + '<br>'.join(html.escape(line) for line in lines) + '</p>'


