<?php

namespace Tests\Unit;

use App\ClubUnio\Services\AzureDocumentReader;
use App\ClubUnio\Services\TenantDocumentStorage;
use PHPUnit\Framework\TestCase;

class ClubhouseImportStoragePathTest extends TestCase
{
    public function test_word_images_and_pdf_are_only_enabled_for_the_import_namespace(): void
    {
        $id = '11111111-2222-4333-8444-555555555555';
        foreach (['pdf', 'docx', 'png', 'jpg'] as $extension) {
            $this->assertTrue(TenantDocumentStorage::storedFilename($id.'.'.$extension, 'clubhouse_import'));
        }
        foreach (['html', 'svg', 'doc', 'docm', 'webp', 'exe'] as $extension) {
            $this->assertFalse(TenantDocumentStorage::storedFilename($id.'.'.$extension, 'clubhouse_import'));
        }
        $this->assertFalse(TenantDocumentStorage::storedFilename($id.'.docx', 'members'));
        $this->assertFalse(TenantDocumentStorage::storedFilename($id.'.docx', 'clubhouse'));
        $this->assertTrue(TenantDocumentStorage::filename($id.'.docx', true));
        $this->assertFalse(TenantDocumentStorage::storedFilename('../'.$id.'.docx', 'clubhouse_import'));
    }

    public function test_references_preserve_profile_tenant_and_object_scope(): void
    {
        $profile = '11111111-2222-4333-8444-555555555555';
        $path = 'clubunio/storage/'.$profile.'/clubhouse_import/12/34/';
        $this->assertSame(['profile' => $profile, 'namespace' => 'clubhouse_import', 'tenant' => '12', 'object' => '34'], TenantDocumentStorage::parse($path));
        $this->assertNull(TenantDocumentStorage::parse(str_replace('/12/', '/0/', $path)));
        $this->assertSame($path.$profile.'.docx', (new AzureDocumentReader)->blobPath($path, $profile.'.docx'));
    }
}
