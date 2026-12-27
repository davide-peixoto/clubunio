<?php

namespace App\ClubUnio\Services;

use Illuminate\Support\Facades\Http;

class PlatformWikiEditor
{
    public static function version(string $title, string $body): string
    {
        return hash('sha256', $title."\0".$body);
    }

    public function available(string $env): bool
    {
        return in_array($env, ['dev', 'stage'], true) && extension_loaded('sodium')
            && is_readable(storage_path("app/private/owner-wiki-editor-$env.key"));
    }

    public function save(string $env, #[\SensitiveParameter] string $subject, #[\SensitiveParameter] array $draft): string
    {
        if (!$this->available($env)) return 'failed';
        $key = file_get_contents(storage_path("app/private/owner-wiki-editor-$env.key"));
        if (strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) return 'failed';
        $id = bin2hex(random_bytes(16));
        $payload = ['id'=>$id, 'time'=>time(), 'env'=>$env,
            'editor'=>hash_hmac('sha256', "editor:$env:$subject", $key)] + $draft;
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $raw = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $result = Http::withoutRedirecting()->connectTimeout(3)->timeout(12)
            ->withBody($nonce.sodium_crypto_secretbox($raw, $nonce, $key), 'application/octet-stream')
            ->post('https://erp-dev.clubunio.com/clubunio-kb/edit-'.$env);
        if ($result->status() === 409) return 'conflict';
        $raw = $result->body();
        if (!$result->ok() || strlen($raw) < 41 || strlen($raw) > 4096) return 'failed';
        $plain = sodium_crypto_secretbox_open(substr($raw, 24), substr($raw, 0, 24), $key);
        if ($plain === false) return 'failed';
        $ack = json_decode($plain, true, 5, JSON_THROW_ON_ERROR);
        $expected = ['id'=>$id, 'env'=>$env, 'locale'=>$draft['locale'], 'scope'=>$draft['scope']];
        $expected += ($draft['action'] ?? '') === 'review'
            ? ['version'=>$draft['version'],'action'=>'review']
            : ['version'=>self::version($draft['title'], $draft['body'])];
        foreach ($expected as $field => $value) {
            if (($ack[$field] ?? null) !== $value) return 'failed';
        }
        return 'saved';
    }
}
