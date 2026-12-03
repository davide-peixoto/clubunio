"""Offline evidence review. A historical receipt never proves today's inventory count."""
import argparse
import csv
import hashlib
import json
import logging
from pathlib import Path
import re


REASONS = {
    'non_material_test': ('Testbeleg/UID-Auszug, kein Materialbestand.', 'Test receipt/UID extract, not material stock.'),
    'unsigned': ('Offene Quittung: Empfang nicht bestaetigt.', 'Open receipt: receipt of goods not confirmed.'),
    'current_custody_unconfirmed': ('Historischer Empfang belegt; heutigen Verbleib und Zustand bestaetigen.', 'Historical receipt evidenced; confirm current custody and condition.'),
    'evidence_incomplete': ('Nachweis oder Zuordnung unvollstaendig; manuell pruefen.', 'Evidence or ownership incomplete; review manually.'),
}


def classify(receipt, text, verified, appendix):
    if not verified:
        return 'evidence_incomplete'
    if 'CHE-115.307.784' in text and 'UID' in text and receipt['title'].strip().lower() == 'test':
        return 'non_material_test'
    if receipt.get('source_state') != 'UNTERSCHRIEBEN':
        return 'unsigned'
    if not receipt.get('signed_at') or not receipt.get('signed_sha256') or not appendix:
        return 'evidence_incomplete'
    return 'current_custody_unconfirmed'


def build(home, target):
    from pypdf import PdfReader
    audit = json.loads((home / f'audit-{target}.json').read_text(encoding='utf-8-sig'))
    if audit['database'] != f'clubunio_{target}':
        raise ValueError('Wrong database evidence')
    tables = audit['tables']
    members = {(m['tenant_id'], m['id']): m for m in tables['members']}
    manifest = home / (f'pdf-audit-{target}-private-source.json' if target == 'prod' else f'pdf-audit-{target}.json')
    documents = json.loads(manifest.read_text(encoding='utf-8-sig')) if manifest.exists() else []
    proofs = {(d['tenant_id'], d['receipt_id'], d['kind']): d for d in documents}
    rows = []
    for receipt in tables['legacy_material_receipts']:
        original, preferred = '', ''
        verified = True
        for kind in ['original', 'preferred']:
            proof = proofs.get((receipt['tenant_id'], receipt['id'], kind), {})
            path = home / f'pdfs-{target}' / f"{receipt['id']}-{kind}.pdf"
            expected = (receipt.get('signed_sha256') or receipt.get('original_sha256')) if kind == 'preferred' else receipt.get('original_sha256')
            if not proof.get('verified') or not path.exists():
                verified = False
                continue
            actual = hashlib.sha256(path.read_bytes()).hexdigest()
            if actual != expected or actual != proof.get('sha256'):
                verified = False
                continue
            text = '\n'.join(page.extract_text() or '' for page in PdfReader(path).pages)
            if kind == 'original':
                original = text
            else:
                preferred = text
        member = members.get((receipt['tenant_id'], receipt['member_id']))
        appendix = bool(receipt.get('original_sha256') and receipt['original_sha256'] in preferred
                        and re.search(r'Quittung:\s*' + re.escape(str(receipt['source_id'])) + r'\b', preferred))
        category = classify(receipt, original, verified and member is not None, appendix)
        polo = re.search(r'1\s+6326-105\s+Polo-Shirt\s+rot/weiss\s+(XL|XS|S|M|L)\s+39[.]00', original)
        item = '6326-105 Polo-Shirt rot/weiss' if polo else ('Key / Schluessel' if 'WZ1735' in original else '')
        quantity = 1 if polo or re.search(r'Anzahl:\s*1\s+Schl', original) else ''
        reason_de, reason_en = REASONS[category]
        rows.append(dict(environment=target, tenant_id=receipt['tenant_id'], receipt_id=receipt['id'],
                         legacy_source_id=receipt['source_id'], member_id=receipt['member_id'],
                         member_legacy_id=member.get('legacy_id', '') if member else '',
                         member=' '.join(filter(None, [member.get('first_name'), member.get('last_name')])) if member else '',
                         title=receipt['title'], source_state=receipt['source_state'],
                         signed_at_database=receipt.get('signed_at') or '',
                         signed_at_pdf=(re.search(r'Zeitpunkt \(UTC\):\s*([^\n]+)', preferred).group(1)
                                        if re.search(r'Zeitpunkt \(UTC\):\s*([^\n]+)', preferred) else ''),
                         article=item, historical_quantity=quantity, size=polo.group(1) if polo else '',
                         hashes_verified=verified, signature_appendix_matches=appendix,
                         category=category, reason_de=reason_de, reason_en=reason_en,
                         safe_opening_quantity='', original_sha256=receipt.get('original_sha256') or '',
                         signed_sha256=receipt.get('signed_sha256') or ''))
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('private_directory', type=Path)
    args = parser.parse_args()
    logging.getLogger('pypdf').setLevel(logging.ERROR)
    rows = [row for target in ['dev', 'stage', 'prod'] for row in build(args.private_directory, target)]
    output = args.private_directory / 'material-review-private.csv'
    with output.open('x', encoding='utf-8-sig', newline='') as handle:
        writer = csv.DictWriter(handle, fieldnames=list(rows[0]), delimiter=';')
        writer.writeheader()
        writer.writerows(rows)
    output.chmod(0o600)
    print(json.dumps({'cases': len(rows), 'categories': {k: sum(r['category'] == k for r in rows) for k in REASONS},
                      'safe_opening_counts': 0, 'database_writes': 0, 'private_report': str(output)}))


if __name__ == '__main__':
    main()
