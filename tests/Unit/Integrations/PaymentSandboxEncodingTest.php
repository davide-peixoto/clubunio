<?php

namespace Tests\Unit\Integrations;

use Tests\TestCase;

final class PaymentSandboxEncodingTest extends TestCase
{
    public function test_sandbox_catalogs_can_be_serialized_for_platform_rendering(): void
    {
        foreach (['de', 'en'] as $locale) {
            $catalog = require lang_path($locale.'/payment_sandbox.php');
            $json = json_encode($catalog, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $this->assertNotEmpty($json);
            if ($locale === 'de') $this->assertStringContainsString('Testzugänge für', $json);
        }
    }

    public function test_sandbox_views_have_valid_utf8_separators(): void
    {
        foreach (['clubunio/platform/integrations.blade.php', 'clubunio/payments/sandbox-return.blade.php'] as $view) {
            $this->assertSame(1, preg_match('//u', file_get_contents(resource_path('views/'.$view))), $view);
        }
    }
}
