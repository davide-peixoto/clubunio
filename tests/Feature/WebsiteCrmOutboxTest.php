<?php

namespace Tests\Feature;

use App\ClubUnio\Services\WebsiteCrmOutbox;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class WebsiteCrmOutboxTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/clubunio-crm-test-'.bin2hex(random_bytes(10));
        mkdir($this->directory, 0700);
        file_put_contents($this->directory.'/key', random_bytes(32));
        touch($this->directory.'/enabled');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') as $file) unlink($file);
        @unlink($this->directory.'/.lock');
        rmdir($this->directory);
        parent::tearDown();
    }

    public function test_durable_encrypted_submission_is_idempotent_before_and_after_delivery(): void
    {
        $outbox = new WebsiteCrmOutbox($this->directory);
        $data = ['club' => 'Example Club', 'name' => 'Test Contact', 'email' => 'qa@example.invalid', 'kind' => 'both', 'message' => 'Vertraulicher Freitext'];
        $id = $outbox->enqueue($data, 'de', '12345678-1234-1234-1234-123456789abc');
        $this->assertSame($id, $outbox->enqueue($data, 'de', '12345678-1234-1234-1234-123456789abc'));
        $raw = file_get_contents($this->directory.'/'.$id.'.pending');
        $this->assertStringNotContainsString('qa@example.invalid', $raw);
        $plain = openssl_decrypt(substr($raw, 12, -16), 'aes-256-gcm', file_get_contents($this->directory.'/key'),
            OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, -16), 'clubunio-website-crm-v1');
        $record = json_decode($plain, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($data['message'], $record['message']);
        $this->assertSame($id, $record['request_id']);
        unlink($this->directory.'/'.$id.'.pending');
        file_put_contents($this->directory.'/'.$id.'.sent', '{}');
        $this->assertSame($id, $outbox->enqueue($data, 'de', '12345678-1234-1234-1234-123456789abc'));
        $this->assertSame([], glob($this->directory.'/*.pending'));
    }

    public function test_forms_confirm_durable_crm_acceptance_without_sending_mail(): void
    {
        Mail::shouldReceive('mailer')->never();
        config(['clubunio-marketing.crm_enabled' => true, 'clubunio-marketing.crm_outbox' => $this->directory]);
        foreach (['de', 'en'] as $locale) {
            $this->post('/'.$locale.'/inquiry', ['club' => 'Example Club', 'name' => 'Test Contact',
                'email' => 'qa@example.invalid', 'kind' => 'both', 'message' => 'Test'])
                ->assertStatus(303)->assertSessionHas('marketing_inquiry_sent', true);
        }
        $this->assertCount(2, glob($this->directory.'/*.pending'));
    }

    public function test_unavailable_storage_does_not_confirm_success(): void
    {
        config(['clubunio-marketing.crm_enabled' => true, 'clubunio-marketing.crm_outbox' => $this->directory]);
        unlink($this->directory.'/key');
        $this->post('/en/inquiry', ['club' => 'Example Club', 'name' => 'Test Contact', 'email' => 'qa@example.invalid', 'kind' => 'demo'])
            ->assertSessionHasErrors('inquiry')->assertSessionMissing('marketing_inquiry_sent');
        $this->assertSame([], glob($this->directory.'/*.pending'));
    }

    public function test_existing_mail_notification_is_preserved_alongside_the_crm_record(): void
    {
        config(['clubunio-marketing.crm_enabled' => true, 'clubunio-marketing.crm_outbox' => $this->directory,
            'clubunio-marketing.mail_enabled' => true, 'clubunio-marketing.mail_from' => 'website@example.invalid',
            'mail.mailers.clubunio_marketing' => ['transport' => 'array', 'host' => 'smtp.example.invalid']]);
        $mailer = Mail::mailer('clubunio_marketing');
        $this->post('/en/inquiry', ['club' => 'Example Club', 'name' => 'Test Contact', 'email' => 'qa@example.invalid', 'kind' => 'demo'])
            ->assertSessionHas('marketing_inquiry_sent', true);
        $this->assertCount(1, glob($this->directory.'/*.pending'));
        $this->assertCount(1, $mailer->getSymfonyTransport()->messages());
    }
}
