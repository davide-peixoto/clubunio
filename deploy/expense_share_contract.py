"""Pure release validation shared by the local builder and pinned remote helpers."""
import base64
import hashlib
import math
import re
import time
from pathlib import Path

NAMES = [
 'app/ClubUnio/Api/ApiErrors.php', 'app/ClubUnio/Http/ExpensePortalController.php',
 'app/ClubUnio/Mobile/AzureExpenseOcrProvider.php', 'app/ClubUnio/Mobile/MobileExpenseCommands.php',
 'app/ClubUnio/Mobile/MobileExpenseController.php', 'app/ClubUnio/Mobile/MobileExpenseData.php',
 'app/ClubUnio/Mobile/MobileExpenseOptions.php', 'app/ClubUnio/Mobile/MobileExpenseRoutes.php',
 'app/ClubUnio/Mobile/MobileExpenseSharedReceipts.php', 'app/ClubUnio/Mobile/SharedExpenseMail.php',
 'app/ClubUnio/Resources/ExpenseFields.php', 'app/ClubUnio/Resources/ExpenseTypeResource.php',
 'app/ClubUnio/Resources/Relations/ExpenseLinesRelationManager.php',
 'app/ClubUnio/Services/ExpenseService.php', 'app/ClubUnio/Services/ExpenseMatchIntegrity.php', 'app/ClubUnio/Services/CatalogService.php',
 'app/ClubUnio/Services/ExpenseMatchValidationException.php',
 'database/clubunio/2026_12_07_210000_expense_match_integrity.php',
 'lang/de/expense_match.php', 'lang/en/expense_match.php', 'lang/de/expense_share.php', 'lang/en/expense_share.php',
 'resources/views/clubunio/portal/expense-line-form.blade.php', 'resources/views/clubunio/portal/expense.blade.php',
 'tools/expense-share-native-qa.php',
 'app/ClubUnio/Mobile/OpenAiExpenseOcrProvider.php', 'app/ClubUnio/Mobile/OpenAiExpenseOcrWork.php',
 'app/ClubUnio/Mobile/MobileExpenseOcr.php', 'app/ClubUnio/Mobile/MobileExpenseOcrProvenance.php',
 'app/ClubUnio/Services/TenantAiGateway.php', 'app/Console/Commands/ExpireMobileExpenseOcr.php',
 'config/clubunio-expense-ocr.php', 'lang/de/expense_ocr.php', 'lang/en/expense_ocr.php',
 'lang/de/tenant_ai.php', 'lang/en/tenant_ai.php',
 'resources/views/clubunio/tenant-ai-settings.blade.php',
 'tools/expense-openai-native-probe.php',
]
PROTECTED = ['.env', 'bootstrap/cache/config.php', 'composer.lock',
 'app/ClubUnio/Services/MessageDeliveryGate.php', 'config/clubunio-message-delivery.php']
MIGRATION = 'database/clubunio/2026_12_07_210000_expense_match_integrity.php'
RUNTIME_SOURCES = ['app/ClubUnio/Services/ExpenseMatchIntegrity.php', 'app/ClubUnio/Services/ExpenseService.php',
 'app/ClubUnio/Mobile/SharedExpenseMail.php', 'app/ClubUnio/Mobile/MobileExpenseSharedReceipts.php', 'app/ClubUnio/Mobile/MobileExpenseController.php',
 'app/ClubUnio/Mobile/OpenAiExpenseOcrProvider.php', 'app/ClubUnio/Mobile/OpenAiExpenseOcrWork.php',
 'app/ClubUnio/Services/TenantAiGateway.php', 'app/ClubUnio/Services/CatalogService.php']
NATIVE_CHECKS = {'legacy_rows_not_guessed_or_claimed', 'legacy_values_and_revision_unchanged', 'deterministic_categories_only',
 'restricted_app_role', 'secondary_same_copy_identity', 'concurrent_staff_waits_for_first_claim', 'committed_competitor_rejected_atomically',
 'failed_competitor_leaves_no_partial_line_or_claim', 'independent_laundry_category_allowed', 'paid_claim_still_blocks',
 'final_rejection_releases_claim', 'reopening_cannot_reclaim_other_staff_match', 'failed_reopen_preserves_rejected_status',
 'line_reactivation_rechecks_unique_claim', 'header_reactivation_rechecks_unique_claim', 'status_catalogue_recode_cannot_bypass_reacquisition',
 'failed_status_recode_preserves_catalogue', 'moving_line_to_rejected_header_releases_claim', 'moving_line_to_open_header_reacquires_claim',
 'unknown_federation_match_fk_rejected', 'match_and_exception_database_exclusive', 'federation_source_unchanged', 'no_provider_calls',
 'source_metadata_pair_required', 'source_digest_format_guarded'}
NATIVE_CHECKS |= {'native_candidate_schema_alias', 'native_openai_pdf_first_page_only',
 'native_openai_candidate_gateway_executes', 'native_openai_explicit_provider_meta',
 'native_openai_usage_task_and_cost', 'native_openai_remote_file_cleanup',
 'native_openai_privacy_and_stable_request_id', 'native_candidate_autoload_OpenAiExpenseOcrProvider',
 'native_candidate_autoload_OpenAiExpenseOcrWork', 'native_candidate_autoload_TenantAiGateway',
 'native_openai_synthetic_fixture_rolled_back'}
NATIVE_CHECKS |= {'native_openai_worker_fresh_source', 'native_openai_worker_provenance_strict'}

def require(condition, message):
    if not condition:
        raise RuntimeError(message)

def sha(data):
    return hashlib.sha256(data).hexdigest()

def native(data):
    return data.replace(b'\r\n', b'\n').replace(b'clubora.', b'clubunio.')

def migration_sql(data):
    text = native(data).decode('utf-8')
    marker = "return <<<'SQL'\n"
    require(text.count(marker) == 1 and text.count('\nSQL;') == 1, 'Exact migration heredoc required')
    sql = text.split(marker, 1)[1].split('\nSQL;', 1)[0]
    require(sql.startswith('ALTER TABLE clubunio.expense_types ADD COLUMN') and not re.search(r'\b(?:DROP|TRUNCATE)\b', sql, re.I), 'Additive expense migration required')
    return sql

def build_ddl(environment, sql):
    require(environment in ['dev', 'stage', 'prod'], 'Unknown release target')
    migration = Path(MIGRATION).stem
    grant = "DO $$ BEGIN EXECUTE format('GRANT SELECT,INSERT,UPDATE,DELETE ON clubunio.expense_match_claims TO %I', 'clubunio_' || '"+environment+"_app'); END $$;"
    return "BEGIN;\nSET LOCAL lock_timeout='10s';\nSET LOCAL statement_timeout='90s';\nDO $$ BEGIN IF current_database()<>'clubunio_"+environment+"' THEN RAISE EXCEPTION 'WRONG_EXPENSE_RELEASE_DATABASE'; END IF; END $$;\n"+sql+"\n"+grant+"\nLOCK TABLE clubunio.migrations IN SHARE ROW EXCLUSIVE MODE;\nINSERT INTO clubunio.migrations(migration,batch) SELECT '"+migration+"',COALESCE(MAX(batch),0)+1 FROM clubunio.migrations;\nCOMMIT;\n"

def validate_manifest(manifest, environment=None):
    target = manifest.get('target')
    require(target in ['dev', 'stage', 'prod'] and (environment is None or target == environment), 'Release target mismatch')
    require(re.fullmatch('[a-f0-9]{40}', manifest.get('source_commit', '')) is not None, 'Pinned source commit required')
    require(set(manifest.get('files', {})) == set(NAMES) and set(manifest.get('before', {})) == set(NAMES), 'Exact expense file whitelist required')
    require(set(manifest.get('protected_before', {})) == set(PROTECTED), 'Exact protected file set required')
    for value in [*manifest['before'].values(), *manifest['protected_before'].values()]:
        require(value is None or (isinstance(value, str) and re.fullmatch('[a-f0-9]{64}', value)), 'Invalid source hash')
    files = {name: base64.b64decode(value, validate=True) for name, value in manifest['files'].items()}
    require(manifest.get('ddl') == build_ddl(target, migration_sql(files[MIGRATION])), 'DDL differs from packaged migration')
    require(manifest.get('ddl_sha256') == sha(manifest['ddl'].encode()), 'DDL fingerprint mismatch')
    return files

def copy_ddl(manifest, target):
    validate_manifest(manifest)
    require(re.fullmatch('clubunio_expense_qa_[a-f0-9]{8}', target) is not None, 'Explicit native QA copy required')
    guard = "IF current_database()<>'clubunio_"+manifest['target']+"'"
    require(manifest['ddl'].count(guard) == 1, 'Single release database guard required')
    return manifest['ddl'].replace(guard, "IF current_database()<>'"+target+"'", 1)

def verify_files(root, manifest):
    for group in ['before', 'protected_before']:
        for name, expected in manifest[group].items():
            verify_path(root, name, expected)

def verify_path(root, name, expected):
    root = Path(root).resolve()
    path = root/name
    require(not path.is_symlink() and path.resolve().is_relative_to(root), 'Release path escaped its root')
    actual = sha(path.read_bytes()) if path.is_file() else None
    require(actual == expected, 'Native source/protected drift: '+name)

def verify_copy_proof(proof, manifest, files, now=None):
    require(proof.get('target') == manifest['target'] and proof.get('source_commit') == manifest['source_commit'], 'Copy proof target/commit mismatch')
    require(proof.get('ddl_sha256') == manifest['ddl_sha256'] and proof.get('copy_removed') is True, 'Copy proof DDL/cleanup mismatch')
    require(proof.get('files') == {n: sha(b) for n, b in files.items()}, 'Copy proof file fingerprints mismatch')
    completed = proof.get('completed_epoch')
    require(isinstance(completed, (int, float)) and math.isfinite(completed) and 0 <= (time.time() if now is None else now)-completed <= 10800, 'Fresh copy proof required')
    qa = proof.get('qa', {})
    require(qa.get('target') == manifest['target'] and re.fullmatch('clubunio_expense_qa_[a-f0-9]{8}', qa.get('database', '')) is not None, 'QA target/copy mismatch')
    require(qa.get('failed') == 0 and qa.get('copy_only') is True and qa.get('scratch_removed') is True, 'Native QA failed or cleanup missing')
    require(NATIVE_CHECKS.issubset(set(qa.get('checks', []))), 'Native QA contract checks missing')
    require(qa.get('sql_sha256') == sha(migration_sql(files[MIGRATION]).encode()) and qa.get('migration_sha256') == sha(files[MIGRATION]), 'QA migration/SQL fingerprint mismatch')
    require(qa.get('runtime_sources_sha256') == {n: sha(files[n]) for n in RUNTIME_SOURCES}, 'QA service source fingerprints mismatch')
    require(set(proof.get('preserved_tables', {})) == {'expenses', 'expense_lines', 'mobile_expense_receipts', 'sfv_schedule'}
        and all(value.get('before') and value.get('before') == value.get('after') for value in proof['preserved_tables'].values()), 'Native copy business values changed')
    require(qa.get('provider_calls') == 0 and qa.get('outbound_delivery') == 0, 'Native QA attempted outbound delivery')

def require_prod_ticket(environment, ticket):
    require(environment != 'prod' or (isinstance(ticket, str) and bool(ticket.strip())), 'Fresh release wrapper ticket required')
