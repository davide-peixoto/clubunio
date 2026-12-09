"""Offline release invariants: native merges, isolated DDL and private ENV preservation."""
import importlib.util,json,subprocess,tempfile,unittest
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('accounting_release',ROOT/'tools/release-accounting-platform.py')
release=importlib.util.module_from_spec(spec);spec.loader.exec_module(release)

class AccountingReleaseTests(unittest.TestCase):
 def test_sql_checksum_matches_actual_cross_platform_file_bytes(self):
  sql="BEGIN;\nSELECT 'guard';\nROLLBACK;\n"
  with tempfile.TemporaryDirectory() as folder:
   path=Path(folder)/'migration.sql';pin=release.write_sql(path,sql)
   self.assertEqual(sql.encode('utf-8'),path.read_bytes())
   self.assertNotIn(b'\r',path.read_bytes())
   self.assertEqual(release.sha(path.read_bytes()),pin)
 def env(self,source,flags):
  code="require $argv[1];$d=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);try{echo json_encode(['ok'=>true,'env'=>accountingReleaseEnvironment($d['env'],$d['flags'])]);}catch(LogicException){echo json_encode(['ok'=>false]);}"
  result=subprocess.check_output(['php','-r',code,str(ROOT/'deploy/accounting-platform-config.php')],input=json.dumps({'env':source,'flags':flags}).encode())
  return json.loads(result)
 def test_env_preserves_private_settings_and_crlf(self):
  source='APP_KEY=existing-private-placeholder\r\nexport CLUBUNIO_ACCOUNTING_FRAMEWORK_ENABLED=false\r\nOWNER_CREDENTIAL=unchanged-private-placeholder\r\n'
  result=self.env(source,{'CLUBUNIO_ACCOUNTING_FRAMEWORK_ENABLED':True,'CLUBUNIO_INTEGRATION_PLATFORM_ENABLED':True})
  self.assertTrue(result['ok']);value=result['env']
  self.assertIn('APP_KEY=existing-private-placeholder\r\n',value)
  self.assertIn('OWNER_CREDENTIAL=unchanged-private-placeholder\r\n',value)
  self.assertIn('CLUBUNIO_ACCOUNTING_FRAMEWORK_ENABLED=true\r\n',value)
  self.assertEqual(value.count('\n'),value.count('\r\n'))
 def test_repeated_flag_patch_is_idempotent(self):
  flags={'CLUBUNIO_ACCOUNTING_FRAMEWORK_ENABLED':True}
  first=self.env('UNRELATED=value\n',flags)['env'];self.assertEqual(first,self.env(first,flags)['env'])
 def test_duplicate_flags_are_refused(self):
  self.assertFalse(self.env('CLUBUNIO_ACCOUNTING_FRAMEWORK_ENABLED=false\nCLUBUNIO_ACCOUNTING_FRAMEWORK_ENABLED=true\n',{'CLUBUNIO_ACCOUNTING_FRAMEWORK_ENABLED':True})['ok'])
 def test_invalid_flag_names_are_refused(self):
  self.assertFalse(self.env('UNCHANGED=yes\n',{'UNSAFE\nINJECT':True})['ok'])
 def test_native_merge_preserves_unrelated_native_changes(self):
  original=''.join('$line'+str(n)+'=0;\n' for n in range(30))
  native=original.replace('$line2=0;','$line2=7;').encode()
  candidate=original.replace('$line25=0;','$line25=9;').encode()
  with tempfile.TemporaryDirectory() as folder:
   merged=release.merge_native('service.php',native,original.encode(),candidate,Path(folder))
  self.assertIn(b'$line2=7;',merged);self.assertIn(b'$line25=9;',merged)
 def test_conflicting_native_changes_stop_before_payload(self):
  with tempfile.TemporaryDirectory() as folder:
   with self.assertRaises(AssertionError):release.merge_native('service.php',b'changed native\n',b'original\n',b'changed feature\n',Path(folder))
 def test_exact_ddl_supports_isolated_copy_and_minimal_history_rights(self):
  payload=json.loads(subprocess.check_output(['php',str(ROOT/'tools/payment-sandbox-stage-migration-sql.php')],cwd=ROOT).decode('utf-8-sig'))
  sql=release.production_sql(payload);copy=sql.replace('clubunio_prod','__CLUBUNIO_REHEARSAL_DATABASE__')
  self.assertNotIn('clubunio_prod',copy);self.assertIn("current_database()<>'__CLUBUNIO_REHEARSAL_DATABASE__'",copy)
  self.assertIn("'clubunio_' || 'prod_app'",copy)
  self.assertEqual(6,sql.count('INSERT INTO clubunio.migrations'))
  self.assertIn('GRANT SELECT,INSERT ON clubunio.integration_payment_attempts TO %I',sql)
  self.assertNotIn('GRANT SELECT,INSERT,UPDATE ON clubunio.integration_payment_attempts TO %I',sql)
  self.assertIn('REVOKE ALL ON SEQUENCE',sql)
 def test_adoption_cli_is_included_in_package(self):
  self.assertIn('app/Console/Commands/AdoptAccountingConnections.php',release.names())

if __name__=='__main__':unittest.main()
