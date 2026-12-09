<?php

namespace Tests\Feature;

use App\ClubUnio\Mobile\MalwareScanner;
use App\ClubUnio\Services\ActiveTenant;
use App\ClubUnio\Services\ClubhouseAccess;
use App\ClubUnio\Services\ClubhouseMenuContent;
use App\ClubUnio\Services\ClubhouseMenuImportDocument;
use App\ClubUnio\Services\ClubhouseMenuImports;
use App\ClubUnio\Services\ClubhouseMenus;
use App\ClubUnio\Services\TenantDocumentStorage;
use App\Livewire\ClubUnio\ClubhouseWorkspace;
use Filament\Facades\Filament;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\ClubhouseFixture;
use Tests\TestCase;

class ClubhouseMenuImportTest extends TestCase
{
    use ClubhouseFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clubhouseFixture();
        $db = DB::connection('clubunio');
        $db->statement('ALTER TABLE clubora.clubhouse_menus ADD COLUMN structured_content TEXT');
        $db->statement('CREATE TABLE clubora.clubhouse_menu_imports(id INTEGER PRIMARY KEY,tenant_id INTEGER,menu_id INTEGER,actor_id INTEGER,revision INTEGER,state TEXT,content TEXT,metadata TEXT,error_code TEXT,original_name TEXT,created_at TEXT,updated_at TEXT,claim_token TEXT,lease_until TEXT,folder TEXT,filename TEXT,mime_type TEXT,size_bytes INTEGER,sha256 TEXT)');
    }

    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    private function content(?string $price = null): array
    {
        return ['version' => 1, 'sections' => [['title' => 'Lunch', 'items' => [['name' => '<script>alert(1)</script>',
            'description' => 'Source wording', 'price_chf' => $price, 'allergens' => [], 'dietary' => []]]]]];
    }

    private function seedImport(string $state = 'review'): int
    {
        $id = app(ClubhouseMenus::class)->save($this->admin, $this->club, null, $this->menu());
        DB::connection('clubunio')->table('clubora.clubhouse_menu_imports')->insert(['id' => 11, 'tenant_id' => 71, 'menu_id' => $id,
            'actor_id' => 1, 'revision' => 1, 'state' => $state, 'content' => json_encode($this->content()), 'metadata' => '{}', 'original_name' => 'source.pdf']);

        return $id;
    }

    public function test_strict_schema_preserves_unknown_prices_and_rejects_guessed_or_executable_fields(): void
    {
        $service = app(ClubhouseMenuContent::class);
        $this->assertSame($this->content(), $service->validate($this->content()));
        foreach (['8.5', 'CHF 8.50', '-1.00', '1e5'] as $price) {
            try {
                $service->validate($this->content($price));
                $this->fail('Invalid price accepted');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        $content = $this->content();
        $content['sections'][0]['items'][0]['html'] = '<img>';
        $this->expectException(ValidationException::class);
        $service->validate($content);
    }

    public function test_apply_is_idempotent_draft_only_and_publication_is_an_immutable_snapshot(): void
    {
        $id = $this->seedImport();
        $menus = app(ClubhouseMenus::class);
        $result = $menus->applyImport($this->admin, $this->club, $id, 1, 11, $this->content());
        $this->assertSame(2, $result['revision']);
        $this->assertFalse($result['is_live']);
        $this->assertSame($this->content(), $result['structured_content']);
        $this->assertSame(2, $menus->applyImport($this->admin, $this->club, $id, 1, 11, $this->content())['revision']);
        $menus->transition($this->admin, $this->club, $id, 2, 'publish');
        $menus->save($this->admin, $this->club, $id, $this->menu(['revision' => 3, 'structured_content' => $this->content('9.50')]));
        $public = $menus->published($this->club, 'web');
        $this->assertNull($public[0]['structured_content']['sections'][0]['items'][0]['price_chf']);
        $html = view('clubunio.clubhouse.structured-content', ['structuredContent' => $this->content()])->render();
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        Http::assertNothingSent();
    }

    public function test_stale_result_cannot_be_applied(): void
    {
        $id = $this->seedImport();
        app(ClubhouseMenus::class)->save($this->admin, $this->club, $id, $this->menu(['revision' => 1]));
        $this->expectException(HttpException::class);
        app(ClubhouseMenus::class)->applyImport($this->admin, $this->club, $id, 2, 11, $this->content());
    }

    public function test_status_is_tenant_bound_and_does_not_leak_storage_locators(): void
    {
        $this->seedImport();
        $status = app(ClubhouseMenus::class)->importStatus($this->admin, $this->club, 11);
        $this->assertSame(11, $status['id']);
        $this->assertArrayNotHasKey('folder', $status);
        $this->assertArrayNotHasKey('filename', $status);
        $this->expectException(HttpException::class);
        app(ClubhouseMenus::class)->importStatus($this->admin, $this->otherClub, 11);
    }

    public function test_expired_claim_is_attention_and_never_retried(): void
    {
        $this->seedImport('running');
        DB::connection('clubunio')->table('clubora.clubhouse_menu_imports')->update(['lease_until' => now()->subMinute()]);
        $this->assertFalse(app(ClubhouseMenuImports::class)->processNext());
        $this->assertSame('attention', DB::connection('clubunio')->table('clubora.clubhouse_menu_imports')->value('state'));
        Http::assertNothingSent();
    }

    public function test_terminal_and_running_jobs_are_never_claimed_again(): void
    {
        $this->seedImport('review');
        app(ClubhouseMenuImports::class)->run(71, 11);
        $this->assertSame('review', DB::connection('clubunio')->table('clubora.clubhouse_menu_imports')->value('state'));
        Http::assertNothingSent();
    }

    public function test_disallowed_upload_type_is_rejected_before_storage_or_provider(): void
    {
        $this->expectException(ValidationException::class);
        app(ClubhouseMenuImportDocument::class)->inspect(UploadedFile::fake()->createWithContent('menu.html', '<html>menu</html>'));
    }

    public function test_owner_sql_is_offline_canonical_and_has_composite_tenant_constraints(): void
    {
        $migration = require base_path('database/clubunio/2026_12_01_010010_clubhouse_menu_import.php');
        $sql = $migration->sql();
        $this->assertStringContainsString('clubora.clubhouse_menu_imports', $sql);
        $this->assertStringContainsString('FOREIGN KEY(tenant_id,menu_id)', $sql);
        $this->assertStringContainsString("'clubhouse'", $sql);
        $this->assertStringNotContainsString('GRANT ', $sql);
        $this->assertStringNotContainsString('clubunio.', $sql);
        $this->assertStringContainsString('cardinality(c.conkey) <> 1', $sql);
        $this->assertStringContainsString('c.conname,c.expression', $sql);
        $this->assertStringContainsString('NOT VALID', $sql);
        $this->assertStringNotContainsString("task IN ('training'", $sql);
    }

    private function fakeImportInfrastructure(int $limit = 10000000): array
    {
        config(['clubunio-tenant-ai.enabled' => true]);
        $db = DB::connection('clubunio');
        $db->statement('CREATE TABLE clubora.tenant_ai_connections(tenant_id INTEGER,project_id TEXT,encrypted_key TEXT,key_hash TEXT,enabled INTEGER,privacy_reviewed INTEGER,verified_fingerprint TEXT,revision INTEGER,mode TEXT,monthly_limit_microusd INTEGER)');
        $db->statement('CREATE TABLE clubora.tenant_ai_usage(id TEXT,tenant_id INTEGER,task TEXT,mode TEXT,project_id TEXT,model TEXT,reserved_microusd INTEGER,actual_microusd INTEGER,state TEXT DEFAULT "running",input_tokens INTEGER,output_tokens INTEGER,search_calls INTEGER,error_code TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $hash = hash('sha256', 'synthetic-key');
        $db->table('clubora.tenant_ai_connections')->insert(['tenant_id' => 71, 'project_id' => 'proj_synthetic',
            'encrypted_key' => Crypt::encryptString('synthetic-key'), 'key_hash' => $hash, 'enabled' => 1, 'privacy_reviewed' => 1,
            'verified_fingerprint' => hash('sha256', 'proj_synthetic|'.$hash), 'revision' => 1, 'mode' => 'own', 'monthly_limit_microusd' => $limit]);
        $memory = new \ArrayObject;
        $storage = $this->mock(TenantDocumentStorage::class);
        $storage->shouldReceive('active')->andReturn(null);
        $storage->shouldReceive('folder')->andReturnUsing(fn ($tenant, $namespace, $id) => 'clubunio/'.$namespace.'/'.$tenant->id.'/'.$id.'/');
        $storage->shouldReceive('put')->andReturnUsing(function ($tenant, $folder, $filename, $bytes, $mime) use ($memory) {
            $memory[$folder.$filename] = $bytes;
        });
        $storage->shouldReceive('read')->andReturnUsing(fn ($tenant, $folder, $filename) => $memory[$folder.$filename]);
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->andReturn(['clean' => true, 'version' => 'synthetic-scanner']);
        $id = app(ClubhouseMenus::class)->save($this->admin, $this->club, null, $this->menu());

        return [$id, UploadedFile::fake()->createWithContent('source.pdf', "%PDF-1.4\nsynthetic menu\n%%EOF"), $memory];
    }

    public function test_upload_is_durable_idempotent_and_makes_no_provider_call_until_worker(): void
    {
        [$menu,$file] = $this->fakeImportInfrastructure();
        $imports = app(ClubhouseMenuImports::class);
        $a = $imports->startImport($this->admin, $this->club, $menu, 1, $file);
        $b = $imports->startImport($this->admin, $this->club, $menu, 1, $file);
        $this->assertSame($a['id'], $b['id']);
        $this->assertSame('queued', $a['state']);
        Http::assertNothingSent();
        Http::fake([
            'api.openai.com/v1/files' => Http::response(['id' => 'file_synthetic']),
            'api.openai.com/v1/files/*' => Http::response([], 200),
            'api.openai.com/v1/responses' => Http::response(['id' => 'resp_synthetic', 'status' => 'completed',
                'usage' => ['input_tokens' => 100, 'output_tokens' => 100],
                'output' => [['content' => [['type' => 'output_text', 'text' => json_encode($this->content('8.50'))]]]]]),
        ]);
        $this->assertTrue($imports->processNext(71));
        $status = $imports->importStatus($this->admin, $this->club, $a['id']);
        $this->assertSame('review', $status['state']);
        $this->assertSame($this->content('8.50'), $status['content']);
        $this->assertFalse($imports->processNext(71));
        $this->assertFalse(app(ClubhouseMenus::class)->get($this->admin, $this->club, $menu)['is_live']);
        $this->assertSame('completed', DB::connection('clubunio')->table('clubora.tenant_ai_usage')->value('state'));
        Http::assertSentCount(3);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.openai.com/v1/files'
            && $request->method() === 'POST'
            && str_contains($request->body(), 'name="expires_after[anchor]"')
            && str_contains($request->body(), 'name="expires_after[seconds]"')
            && ! str_contains($request->body(), 'name="expires_after[]"'));
        $download = $imports->original($this->admin, $this->club, $a['id']);
        $this->assertStringContainsString('attachment', $download->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));
    }

    public function test_budget_denies_before_remote_file_upload(): void
    {
        [$menu,$file] = $this->fakeImportInfrastructure(1);
        $imports = app(ClubhouseMenuImports::class);
        $status = $imports->startImport($this->admin, $this->club, $menu, 1, $file);
        $imports->processNext();
        $this->assertSame('attention', $imports->importStatus($this->admin, $this->club, $status['id'])['state']);
        Http::assertNothingSent();
    }

    public function test_missing_ai_configuration_is_a_form_error_without_an_import_or_provider_call(): void
    {
        [$menu, $file] = $this->fakeImportInfrastructure();
        config(['clubunio-tenant-ai.enabled' => false]);
        try {
            app(ClubhouseMenuImports::class)->startImport($this->admin, $this->club, $menu, 1, $file);
            $this->fail('Missing AI configuration was accepted');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('file', $error->errors());
        }
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.clubhouse_menu_imports')->count());
        Http::assertNothingSent();
    }

    public function test_uncertain_provider_is_never_automatically_retried(): void
    {
        [$menu,$file] = $this->fakeImportInfrastructure();
        $imports = app(ClubhouseMenuImports::class);
        $status = $imports->startImport($this->admin, $this->club, $menu, 1, $file);
        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/responses')) {
                throw new ConnectionException('Synthetic timeout');
            }

            return Http::response(['id' => 'file_synthetic']);
        });
        $imports->processNext();
        $this->assertSame('attention', $imports->importStatus($this->admin, $this->club, $status['id'])['state']);
        $this->assertSame('attention', DB::connection('clubunio')->table('clubora.tenant_ai_usage')->value('state'));
        $this->assertFalse($imports->processNext());
    }

    public function test_revoked_actor_discards_late_provider_result(): void
    {
        [$menu,$file] = $this->fakeImportInfrastructure();
        $imports = app(ClubhouseMenuImports::class);
        $imports->startImport($this->admin, $this->club, $menu, 1, $file);
        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/responses')) {
                DB::connection('clubunio')->table('clubora.accounts')->where('id', 1)->update(['active' => 0]);

                return Http::response(['id' => 'resp_synthetic', 'status' => 'completed', 'usage' => ['input_tokens' => 100, 'output_tokens' => 100],
                    'output' => [['content' => [['type' => 'output_text', 'text' => json_encode($this->content())]]]]]);
            }

            return Http::response(['id' => 'file_synthetic']);
        });
        $imports->processNext();
        $this->assertSame('attention', DB::connection('clubunio')->table('clubora.clubhouse_menu_imports')->value('state'));
        $this->assertNull(DB::connection('clubunio')->table('clubora.clubhouse_menus')->value('structured_content'));
    }

    public function test_docx_tables_are_text_and_images_are_explicit_review_warning(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'cu-test-');
        try {
            $zip = new \ZipArchive;
            $zip->open($path, \ZipArchive::OVERWRITE);
            $zip->addFromString('[Content_Types].xml', '<Types/>');
            $zip->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:tbl><w:tr><w:tc><w:p><w:r><w:t>Soup</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>CHF 8.50</w:t></w:r></w:p></w:tc></w:tr></w:tbl></w:body></w:document>');
            $zip->addFromString('word/media/image1.png', 'synthetic-image');
            $zip->close();
            $word = app(ClubhouseMenuImportDocument::class)->word($path);
            $this->assertSame("Soup\tCHF 8.50", $word['text']);
            $this->assertSame(['word_images_not_extracted'], $word['warnings']);
        } finally {
            @unlink($path);
        }
    }

    public function test_zip_bomb_is_rejected_without_extracting_entries(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'cu-test-');
        try {
            $zip = new \ZipArchive;
            $zip->open($path, \ZipArchive::OVERWRITE);
            $zip->addFromString('word/document.xml', str_repeat('A', 1000000));
            $zip->close();
            $this->expectException(ValidationException::class);
            app(ClubhouseMenuImportDocument::class)->word($path);
        } finally {
            @unlink($path);
        }
    }

    public function test_malware_rejection_and_inconclusive_scan_fail_closed(): void
    {
        $scanner = $this->mock(MalwareScanner::class);
        $scanner->shouldReceive('scan')->once()->andReturn(['clean' => false, 'version' => 'test']);
        try {
            app(ClubhouseMenuImportDocument::class)->inspect(UploadedFile::fake()->createWithContent('source.pdf', "%PDF-1.4\n%%EOF"));
            $this->fail('Malware accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }
        $scanner->shouldReceive('scan')->once()->andReturn(['clean' => true, 'version' => '']);
        $this->expectException(HttpException::class);
        app(ClubhouseMenuImportDocument::class)->inspect(UploadedFile::fake()->createWithContent('source.pdf', "%PDF-1.4\n%%EOF"));
    }

    public function test_spoofed_image_signature_is_rejected(): void
    {
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->andReturn(['clean' => true, 'version' => 'test']);
        $this->expectException(ValidationException::class);
        app(ClubhouseMenuImportDocument::class)->inspect(UploadedFile::fake()->createWithContent('source.png', "%PDF-1.4\n%%EOF"));
    }

    public function test_web_editor_persists_structured_sections_without_model_markup(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('clubunio'));
        Filament::setTenant($this->club, isQuiet: true);
        auth('clubunio')->setUser($this->admin);
        $active = $this->mock(ActiveTenant::class);
        $active->shouldReceive('key')->andReturn('clubhouse-import-test');
        $active->shouldReceive('assertSnapshot')->andReturnNull();
        $page = Livewire::test(ClubhouseWorkspace::class, ['tenantId' => 71]);
        $page->call('selectTab', 'menus')->call('mountAction', 'newMenu')->set('mountedActions.0.data',
            $this->menu(['structured_content' => $this->content('8.50')]))->call('callMountedAction')->assertHasNoErrors();
        $stored = DB::connection('clubunio')->table('clubora.clubhouse_menus')->value('structured_content');
        $this->assertSame($this->content('8.50'), json_decode($stored, true));
        $page->assertDontSee('<script>alert(1)</script>', false);
        Http::assertNothingSent();
    }

    public function test_import_catalogues_match_and_have_no_empty_messages(): void
    {
        $de = require lang_path('de/clubhouse_import.php');
        $en = require lang_path('en/clubhouse_import.php');
        $this->assertSame(array_keys($de), array_keys($en));
        foreach ([$de, $en] as $catalogue) {
            foreach ($catalogue as $value) {
                $this->assertNotSame('', trim($value));
            }
        }
    }

    public function test_request_only_grant_cannot_unlock_menu_management(): void
    {
        $db = DB::connection('clubunio');
        $db->statement('ALTER TABLE clubora.clubhouse_grants ADD COLUMN requests_write INTEGER DEFAULT 0');
        $db->statement('ALTER TABLE clubora.clubhouse_grants ADD COLUMN requests_approve INTEGER DEFAULT 0');
        $access = app(ClubhouseAccess::class);
        $access->grant($this->admin, $this->club, 2, ['hours_write' => false, 'menus_write' => false, 'menus_publish' => false,
            'requests_write' => true, 'requests_approve' => true, 'active' => true, 'revision' => 0, 'reason' => 'Synthetic request-only grant']);
        $this->assertFalse($access->allows($this->trainer, $this->club, 'view'));
        $this->assertFalse($access->allows($this->trainer, $this->club, 'menus.write'));
        $this->assertFalse($access->allows($this->trainer, $this->club, 'menus.publish'));
    }

    public function test_credentials_change_after_file_upload_blocks_paid_response(): void
    {
        [$menu,$file] = $this->fakeImportInfrastructure();
        $imports = app(ClubhouseMenuImports::class);
        $imports->startImport($this->admin, $this->club, $menu, 1, $file);
        Http::fake(function ($request) {
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/files')) {
                DB::connection('clubunio')->table('clubora.tenant_ai_connections')->increment('revision');
            }

            return Http::response(['id' => 'file_synthetic']);
        });
        $imports->processNext();
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/responses'));
        $this->assertSame('attention', DB::connection('clubunio')->table('clubora.tenant_ai_usage')->value('state'));
        $this->assertFalse($imports->processNext());
    }

    public function test_document_model_allowlist_is_enforced_before_upload(): void
    {
        [$menu,$file] = $this->fakeImportInfrastructure();
        config(['clubunio-tenant-ai.clubhouse.pdf_models' => []]);
        $imports = app(ClubhouseMenuImports::class);
        $imports->startImport($this->admin, $this->club, $menu, 1, $file);
        $imports->processNext();
        Http::assertNothingSent();
        $this->assertSame('attention', DB::connection('clubunio')->table('clubora.clubhouse_menu_imports')->value('state'));
    }

    public function test_original_hash_mismatch_prevents_provider_call(): void
    {
        [$menu, $file, $memory] = $this->fakeImportInfrastructure();
        $imports = app(ClubhouseMenuImports::class);
        $status = $imports->startImport($this->admin, $this->club, $menu, 1, $file);
        foreach ($memory as $key => $bytes) {
            $memory[$key] = 'tampered original';
        }
        $imports->processNext();
        $status = $imports->importStatus($this->admin, $this->club, $status['id']);
        $this->assertSame('attention', $status['state']);
        $this->assertSame('original_validation', $status['metadata']['error']['stage']);
        Http::assertNothingSent();
    }

    public function test_image_only_word_is_manual_review_without_paid_call(): void
    {
        [$menu] = $this->fakeImportInfrastructure();
        $path = tempnam(sys_get_temp_dir(), 'cu-test-');
        try {
            $zip = new \ZipArchive;
            $zip->open($path, \ZipArchive::OVERWRITE);
            $zip->addFromString('[Content_Types].xml', '<Types/>');
            $zip->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body/></w:document>');
            $zip->addFromString('word/media/image1.png', 'synthetic-image');
            $zip->close();
            $file = UploadedFile::fake()->createWithContent('image-only.docx', file_get_contents($path));
            $imports = app(ClubhouseMenuImports::class);
            $status = $imports->startImport($this->admin, $this->club, $menu, 1, $file);
            $imports->processNext();
            $status = $imports->importStatus($this->admin, $this->club, $status['id']);
            $this->assertSame('review', $status['state']);
            $this->assertSame(['version' => 1, 'sections' => []], $status['content']);
            $this->assertContains('word_no_text', $status['metadata']['warnings']);
            $this->assertContains('word_images_not_extracted', $status['metadata']['warnings']);
            Http::assertNothingSent();
        } finally {
            @unlink($path);
        }
    }

    public function test_jsonb_object_key_order_does_not_break_idempotence_or_relax_scalar_types(): void
    {
        $content = $this->content('8.50');
        $reordered = ['sections' => $content['sections'], 'version' => 1];
        $reordered['sections'][0]['items'][0] = array_reverse($reordered['sections'][0]['items'][0], true);
        $service = app(ClubhouseMenuContent::class);
        $this->assertTrue($service->equals($content, $reordered));
        $reordered['sections'][0]['items'][0]['description'] = null;
        $this->assertFalse($service->equals($content, $reordered));
        $id = $this->seedImport();
        $menus = app(ClubhouseMenus::class);
        $menus->applyImport($this->admin, $this->club, $id, 1, 11, $content);
        $dbContent = ['sections' => $content['sections'], 'version' => 1];
        DB::connection('clubunio')->table('clubora.clubhouse_menu_imports')->where('id', 11)->update(['content' => json_encode($dbContent)]);
        $this->assertSame(2, $menus->applyImport($this->admin, $this->club, $id, 1, 11, $content)['revision']);
    }

    public function test_root_model_html_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        app(ClubhouseMenuContent::class)->validate($this->content() + ['html' => '<script>untrusted</script>']);
    }

    public function test_failure_metadata_and_audit_contain_only_safe_categories_not_exception_messages(): void
    {
        [$menu,$file] = $this->fakeImportInfrastructure();
        $imports = app(ClubhouseMenuImports::class);
        $status = $imports->startImport($this->admin, $this->club, $menu, 1, $file);
        Http::fake(function ($request) {
            throw new ConnectionException('synthetic-secret-do-not-record');
        });
        $imports->processNext();
        $status = $imports->importStatus($this->admin,$this->club,$status['id']);
        $this->assertSame('provider_uncertain',$status['error_code']);
        $this->assertSame('gateway',$status['metadata']['error']['stage']);
        $this->assertTrue($status['metadata']['error']['gateway_entered']);
        $this->assertStringNotContainsString('synthetic-secret-do-not-record',json_encode($status));
        $event = DB::connection('clubunio')->table('clubora.clubhouse_events')->where('operation','import_attention')->value('data');
        $this->assertStringContainsString('exception_class',$event);
        $this->assertStringNotContainsString('synthetic-secret-do-not-record',$event);
    }
}
