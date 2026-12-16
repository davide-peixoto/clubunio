<?php

namespace App\ClubUnio\Mobile;

use Dompdf\{Dompdf, Options};
use Illuminate\Validation\ValidationException;

/** Treat shared mail as untrusted source material, never as authenticated payment data. */
final class SharedExpenseMail
{
    public function parse(string $kind, string $source, array $headers = []): array
    {
        if (strlen($source) > 1048576 || ! in_array($kind, ['text', 'html', 'eml'], true)) $this->invalid();
        if ($kind === 'eml') {
            $parts = 0;
            [$mailHeaders, $body] = $this->split($source);
            $headers = array_filter([
                'subject' => $this->header($mailHeaders['subject'] ?? ''),
                'from' => $this->header($mailHeaders['from'] ?? ''),
                'sent_at' => $this->header($mailHeaders['date'] ?? ''),
            ], fn ($value) => $value !== '') + $headers;
            [$kind, $source] = $this->body($mailHeaders, $body, 0, $parts) ?? $this->invalid();
        }
        $text = $kind === 'html' ? $this->html($source) : $this->plain($source);
        if (mb_strlen($text) > 65536 || trim($text) === '') $this->invalid();
        $clean = [];
        foreach (['subject' => 300, 'from' => 500, 'sent_at' => 120] as $field => $limit) {
            $clean[$field] = mb_substr(preg_replace('/[\x00-\x1f\x7f]/u', ' ', $this->plain((string) ($headers[$field] ?? ''))), 0, $limit);
        }
        $canonical = ['version' => 1, 'kind' => $kind, 'headers' => $clean, 'text' => $text];
        return $canonical + ['sha256' => hash('sha256', json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)), 'suggestion' => $this->suggest($text)];
    }

    public function pdf(array $mail): string
    {
        $escape = fn ($value) => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<!doctype html><html><head><meta charset="UTF-8"><style>body{font-family:DejaVu Sans;font-size:10pt;line-height:1.4}h1{font-size:15pt}p{overflow-wrap:break-word}.source{color:#596579;font-size:9pt}pre{white-space:pre-wrap;font-family:DejaVu Sans}</style></head><body>';
        $html .= '<h1>'.$escape($mail['headers']['subject'] ?: trans('expense_share.receipt_title')).'</h1>';
        foreach (['from', 'sent_at'] as $key) {
            if ($mail['headers'][$key] !== '') $html .= '<p><strong>'.$escape(trans('expense_share.'.$key)).':</strong> '.$escape($mail['headers'][$key]).'</p>';
        }
        $html .= '<p class="source">'.$escape(trans('expense_share.unverified_source')).'</p><hr><pre>'.$escape($mail['text']).'</pre></body></html>';
        // Only our escaped, static template reaches Dompdf. No remote content, JS or embedded PHP.
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isJavascriptEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']));
        $pdf->setPaper('A4');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();
        return $pdf->output();
    }

    public function suggest(string $text): array
    {
        $result = [];
        // An identifier is only a hint. ExpenseMatchIntegrity independently resolves eligible games.
        preg_match_all('/(?:\b(?:SFV[- ]?(?:Match|Spiel)[- ]?(?:ID|Nr\.?|Nummer)|Match[- ]?ID|Spiel[- ]?(?:ID|Nr\.?|Nummer))\s*[:#]?\s*)([1-9][0-9]{3,11})\b/iu', $text, $ids);
        preg_match_all('/^\h*Spiel\h*:[^\r\n]*?(?:\R\h*){0,2}\(([1-9][0-9]{3,11})\)\h*$/imu', $text, $games);
        $ids[1] = array_merge($ids[1], $games[1]);
        $unique = array_values(array_unique($ids[1]));
        if (count($unique) === 1) $result['sfv_match_id'] = (int) $unique[0];
        preg_match_all('/^Betrag\s*:\s*CHF\s*([0-9]{1,6}(?:[.,][0-9]{2})?)\s*$/imu', $text, $amounts);
        $amounts = array_values(array_unique(array_map(fn ($v) => number_format((float) str_replace(',', '.', $v), 2, '.', ''), $amounts[1])));
        if (count($amounts) === 1 && (float) $amounts[0] > 0) $result['amount'] = $amounts[0];
        if (preg_match('/^Datum\s*:\s*(?:[\p{L}.]+\s+)?([0-9]{1,2})\.([0-9]{1,2})\.([0-9]{4})(?:\s|$)/imu', $text, $date) && checkdate((int) $date[2], (int) $date[1], (int) $date[3])) $result['date'] = sprintf('%04d-%02d-%02d', $date[3], $date[2], $date[1]);
        foreach (['Schiedsrichter' => 'referee', 'Bezahlt durch' => 'payer', 'Team' => 'team_label', 'Spiel' => 'description'] as $label => $field) {
            if (preg_match('/^'.preg_quote($label, '/').'\s*:\s*([^\r\n]+)$/imu', $text, $line)) $result[$field] = mb_substr(trim($line[1]), 0, 300);
        }
        if (isset($result['sfv_match_id']) && (isset($result['referee']) || $this->isRefereeReceiptTitle($text))) {
            $result['match_category'] = 'referee';
        }
        return $result;
    }

    public function isRefereeReceiptTitle(string $text): bool
    {
        return preg_match('/^\h*Schiedsrichter\h*[-–]?\h*Spesen\h*[-–]?\h*Quittung\b/imu', $text) === 1;
    }

    private function plain(string $value): string
    {
        if (! mb_check_encoding($value, 'UTF-8')) $this->invalid();
        return trim(preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u', '', str_replace(["\r\n", "\r"], "\n", $value)));
    }

    private function html(string $source): string
    {
        $source = preg_replace('/<!DOCTYPE\s+html\s*>/iu', '', $source);
        if (! mb_check_encoding($source, 'UTF-8') || preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/iu', $source)) $this->invalid();
        $dom = new \DOMDocument;
        $before = libxml_use_internal_errors(true);
        try { $dom->loadHTML('<?xml encoding="UTF-8">'.$source, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING); }
        finally { libxml_clear_errors(); libxml_use_internal_errors($before); }
        $xpath = new \DOMXPath($dom);
        foreach ($xpath->query('//script|//style|//head|//iframe|//object|//embed|//svg|//math|//form|//template|//*[@hidden]|//*[@aria-hidden="true"]') as $node) $node->parentNode?->removeChild($node);
        foreach ($xpath->query('//*[@style]') as $node) if (preg_match('/(?:display\s*:\s*none|visibility\s*:\s*hidden)/i', $node->getAttribute('style'))) $node->parentNode?->removeChild($node);
        foreach ($xpath->query('//br|//p|//div|//li|//tr|//h1|//h2|//h3') as $node) $node->appendChild($dom->createTextNode("\n"));
        return $this->plain(preg_replace('/\n[\h\n]+/u', "\n\n", $dom->textContent));
    }

    private function split(string $source): array
    {
        $pair = preg_split('/\r?\n\r?\n/', $source, 2);
        if (count($pair) !== 2 || strlen($pair[0]) > 32768) $this->invalid();
        $unfolded = preg_replace('/\r?\n[\t ]+/', ' ', $pair[0]);
        $headers = [];
        foreach (preg_split('/\r?\n/', $unfolded) as $line) {
            if (! preg_match('/^([A-Za-z0-9-]+):[\t ]*(.*)$/', $line, $match)) $this->invalid();
            $key = strtolower($match[1]);
            if (isset($headers[$key])) {
                if (in_array($key, ['content-type', 'content-transfer-encoding', 'content-disposition', 'subject', 'from', 'date'], true)) $this->invalid();
                continue; // Transport headers such as Received legitimately repeat.
            }
            $headers[$key] = $match[2];
        }
        return [$headers, $pair[1]];
    }

    private function header(string $value): string
    {
        $decoded = iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
        return $this->plain($decoded === false ? $value : $decoded);
    }

    private function body(array $headers, string $body, int $depth, int &$parts): ?array
    {
        if (++$parts > 20 || $depth > 5) $this->invalid();
        if (preg_match('/^attachment\b/i', $headers['content-disposition'] ?? '')) return null;
        $type = $headers['content-type'] ?? 'text/plain; charset=UTF-8';
        if (str_starts_with(strtolower($type), 'multipart/')) {
            if (! preg_match('/boundary\s*=\s*(?:"([^"\r\n]{1,100})"|([^\s;\r\n]{1,100}))/i', $type, $boundary)) $this->invalid();
            $boundary = $boundary[1] ?: $boundary[2];
            $chunks = preg_split('/^--'.preg_quote($boundary, '/').'(?:--)?[\t ]*\r?$/m', $body);
            if (count($chunks) < 3 || count($chunks) > 22) $this->invalid();
            $best = null;
            foreach (array_slice($chunks, 1, -1) as $chunk) {
                [$childHeaders, $childBody] = $this->split(ltrim($chunk, "\r\n"));
                $candidate = $this->body($childHeaders, $childBody, $depth + 1, $parts);
                if ($candidate && ($best === null || $candidate[0] === 'text')) $best = $candidate;
            }
            return $best;
        }
        if (! preg_match('/^text\/(plain|html)(?:\s*;|$)/i', $type, $mime)) return null;
        $encoding = strtolower(trim($headers['content-transfer-encoding'] ?? '8bit'));
        $body = match ($encoding) {
            'base64' => base64_decode(preg_replace('/\s+/', '', $body), true),
            'quoted-printable' => quoted_printable_decode($body),
            '7bit', '8bit', 'binary', '' => $body,
            default => false,
        };
        if ($body === false || strlen($body) > 262144) $this->invalid();
        if (preg_match('/charset\s*=\s*"?([A-Za-z0-9_-]+)/i', $type, $charset) && strtolower($charset[1]) !== 'utf-8') {
            if (! in_array(strtolower($charset[1]), ['us-ascii', 'iso-8859-1', 'windows-1252'], true)) $this->invalid();
            $body = mb_convert_encoding($body, 'UTF-8', $charset[1]);
        }
        return [$mime[1] === 'html' ? 'html' : 'text', $body];
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['text' => trans('expense_share.invalid_mail')]);
    }
}
