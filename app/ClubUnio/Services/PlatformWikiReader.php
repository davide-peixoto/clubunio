<?php

namespace App\ClubUnio\Services;

use Illuminate\Support\Facades\Http;

class PlatformWikiReader
{
    public function fetch(string $env, string $language, #[\SensitiveParameter] string $subject): ?array
    {
        if (!in_array($env, ['dev','stage'], true) || !in_array($language, ['de','en'], true)) return null;
        $file = storage_path('app/private/owner-wiki-'.$env.'.key');
        if (!is_readable($file)) return null;
        $key = file_get_contents($file);
        if (strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) return [];
        $id = bin2hex(random_bytes(16));
        $request = ['id' => $id, 'time' => time(), 'env' => $env, 'locale' => $language,
            'reader' => hash_hmac('sha256', 'wiki:'.$env.':'.$subject, $key)];
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $box = $nonce.sodium_crypto_secretbox(json_encode($request, JSON_THROW_ON_ERROR), $nonce, $key);
        $result = Http::withoutRedirecting()->connectTimeout(2)->timeout(6)
            ->withBody($box, 'application/octet-stream')
            ->post('https://erp-dev.clubunio.com/clubunio-kb/'.$env);
        if (!$result->ok()) return [];
        $raw = $result->body();
        if (strlen($raw) < 41 || strlen($raw) > 100000) return [];
        $plain = sodium_crypto_secretbox_open(substr($raw, 24), substr($raw, 0, 24), $key);
        if ($plain === false) return [];
        $data = json_decode($plain, true, 8, JSON_THROW_ON_ERROR);
        if (($data['id'] ?? null) !== $id || ($data['env'] ?? null) !== $env
            || ($data['locale'] ?? null) !== $language) return [];
        $pages = [];
        foreach (['platform','club_staff'] as $scope) {
            $page = $data['pages'][$scope] ?? null;
            if (!is_string($page['title'] ?? null) || !is_string($page['body'] ?? null)
                || mb_strlen($page['title']) > 160 || mb_strlen($page['body']) > 10000
                || trim($page['title']) === '' || trim($page['body']) === '') return [];
            $pages[$scope] = ['title' => $page['title'], 'body' => $page['body']];
        }
        return $pages;
    }
}
