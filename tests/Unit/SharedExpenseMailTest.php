<?php

namespace Tests\Unit;

use App\ClubUnio\Mobile\{AzureExpenseOcrProvider, SharedExpenseMail};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SharedExpenseMailTest extends TestCase
{
    private function receipt(): string
    {
        return "Spiel: SV Sissach a (Jun.B P) - FC Laufen Selection B18 (Jun.B P) (144128)\nDatum: Sa 10.10.2026 16:00\nSchiedsrichter: Esparza Yves\nBetrag: CHF 50.00\nBezahlt durch: Teixeira Peixoto Davide Jose\nTeam: SV Sissach a (Jun.B P)";
    }

    public function test_mail_without_attachment_produces_reviewable_pdf_and_exact_match_hint(): void
    {
        $mail = app(SharedExpenseMail::class)->parse('text', $this->receipt(), ['subject' => 'SFV receipt', 'from' => 'sfv.asf@football.ch']);
        $this->assertSame(['sfv_match_id' => 144128, 'amount' => '50.00', 'date' => '2026-10-10', 'referee' => 'Esparza Yves', 'payer' => 'Teixeira Peixoto Davide Jose', 'team_label' => 'SV Sissach a (Jun.B P)', 'description' => 'SV Sissach a (Jun.B P) - FC Laufen Selection B18 (Jun.B P) (144128)', 'match_category' => 'referee'], $mail['suggestion']);
        $pdf = app(SharedExpenseMail::class)->pdf($mail);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('%%EOF', substr($pdf, -2048));
        $this->assertSame($mail['sha256'], app(SharedExpenseMail::class)->parse('text', str_replace("\n", "\r\n", $this->receipt()), ['subject' => 'SFV receipt', 'from' => 'sfv.asf@football.ch'])['sha256']);
    }

    public function test_clubcorner_wrapped_match_id_is_kept_in_plain_and_html_imports(): void
    {
        $parser = app(SharedExpenseMail::class);
        $body = str_replace(' (144128)', "\n(144128)", $this->receipt());
        foreach (['text' => $body, 'html' => nl2br(htmlspecialchars($body))] as $kind => $source) {
            $hints = $parser->parse($kind, $source)['suggestion'];
            $this->assertSame(144128, $hints['sfv_match_id']);
            $this->assertSame('referee', $hints['match_category']);
            $this->assertSame('50.00', $hints['amount']);
        }
        $ambiguous = $parser->suggest($body."\nSpiel: Other game\n(144139)");
        $this->assertArrayNotHasKey('sfv_match_id', $ambiguous);
        $this->assertArrayNotHasKey('match_category', $ambiguous);
    }

    public function test_html_strips_active_remote_hidden_content_and_preserves_readable_lines(): void
    {
        $mail = app(SharedExpenseMail::class)->parse('html', '<html><head><title>hidden head</title></head><body><script>bad()</script><img src="https://127.0.0.1/private"><div style="display:none">secret</div><p>Spiel: Team A - Team B (144128)</p><p>Betrag: CHF 50.00</p></body></html>');
        $this->assertStringNotContainsString('bad', $mail['text']);
        $this->assertStringNotContainsString('secret', $mail['text']);
        $this->assertStringNotContainsString('127.0.0.1', $mail['text']);
        $this->assertSame(144128, $mail['suggestion']['sfv_match_id']);
        $this->assertSame('50.00', $mail['suggestion']['amount']);
    }

    public function test_eml_prefers_decoded_plain_body_and_ignores_attachments(): void
    {
        $eml = "Subject: =?UTF-8?B?U0ZWIEJlbGVn?=\r\nFrom: sfv@example.invalid\r\nContent-Type: multipart/mixed; boundary=\"fixture\"\r\n\r\n--fixture\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".base64_encode($this->receipt())."\r\n--fixture\r\nContent-Type: text/plain\r\nContent-Disposition: attachment; filename=ignored.txt\r\n\r\nBetrag: CHF 900.00\r\n--fixture--\r\n";
        $mail = app(SharedExpenseMail::class)->parse('eml', $eml);
        $this->assertSame('SFV Beleg', $mail['headers']['subject']);
        $this->assertSame('50.00', $mail['suggestion']['amount']);
        $this->assertStringNotContainsString('900', $mail['text']);
    }

    public function test_conflicting_totals_or_match_ids_are_not_guessed(): void
    {
        $hints = app(SharedExpenseMail::class)->suggest($this->receipt()."\nBetrag: CHF 90.00\nSFV Match ID: 888888");
        $this->assertArrayNotHasKey('amount', $hints);
        $this->assertArrayNotHasKey('sfv_match_id', $hints);
        $this->assertArrayNotHasKey('date', app(SharedExpenseMail::class)->suggest('Datum: 31.02.2026'));
    }

    public function test_external_entities_are_rejected(): void
    {
        $this->expectException(ValidationException::class);
        app(SharedExpenseMail::class)->parse('html', '<!DOCTYPE html [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><p>&xxe;</p>');
    }

    public function test_oversized_mail_is_rejected_before_rendering(): void
    {
        $this->expectException(ValidationException::class);
        app(SharedExpenseMail::class)->parse('text', str_repeat('a', 65537));
    }

    public function test_ocr_match_hints_do_not_fabricate_financial_values_or_provenance(): void
    {
        $result = app(AzureExpenseOcrProvider::class)->suggestion(['status' => 'succeeded', 'analyzeResult' => [
            'apiVersion' => AzureExpenseOcrProvider::VERSION, 'modelId' => AzureExpenseOcrProvider::MODEL,
            'pages' => [['pageNumber' => 1]], 'documents' => [['fields' => []]], 'content' => $this->receipt(),
        ]]);
        $this->assertSame(144128, $result['suggestion']['SFVMatchID']);
        $this->assertSame('2026-10-10', $result['suggestion']['SpielDatum']);
        $this->assertSame('referee', $result['suggestion']['match_category']);
        $this->assertNull($result['suggestion']['Betrag']);
        $this->assertSame(0, $result['confidence']);
        $this->assertArrayNotHasKey('provenance', $result);
    }
}
