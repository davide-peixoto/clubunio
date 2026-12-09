<?php

namespace App\ClubUnio\Services;

use RuntimeException;

/** Standalone as well as Laravel: no ERP credentials or request data in the webroot. */
final class WebsiteCrmOutbox
{
    public function __construct(private readonly string $directory) {}

    public function enabled(): bool
    {
        return is_file($this->directory.'/enabled');
    }

    public function enqueue(array $fields, string $locale, ?string $requestId = null): string
    {
        if (! $this->enabled() || ! in_array($locale, ['de', 'en'], true)) {
            throw new RuntimeException('CRM outbox unavailable');
        }
        $key = @file_get_contents($this->directory.'/key');
        if (! is_string($key) || strlen($key) !== 32) {
            throw new RuntimeException('CRM outbox unavailable');
        }
        $data = array_intersect_key($fields, array_flip(['kind', 'club', 'name', 'email', 'members', 'plan', 'interests', 'message']));
        $data['locale'] = $locale;
        ksort($data);
        $canonical = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if ($requestId !== null && $requestId !== '' && ! preg_match('/^[a-f0-9-]{36}$/Di', $requestId)) {
            throw new RuntimeException('Invalid request identifier');
        }
        // Non-JavaScript submissions deduplicate the same content for one UTC day.
        $id = hash_hmac('sha256', ($requestId ? strtolower($requestId) : gmdate('Y-m-d')).':'.$canonical, $key);
        $data['request_id'] = $id;
        $data['submitted_at'] = gmdate('c');
        $lock = @fopen($this->directory.'/.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX)) {
            throw new RuntimeException('CRM outbox unavailable');
        }
        $temporary = null;
        try {
            if (is_file($this->directory.'/'.$id.'.sent') || is_file($this->directory.'/'.$id.'.pending')) {
                return $id;
            }
            if (count(glob($this->directory.'/*.pending')) >= 5000) {
                throw new RuntimeException('CRM outbox capacity reached');
            }
            $nonce = random_bytes(12);
            $cipher = openssl_encrypt(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, 'clubunio-website-crm-v1');
            if ($cipher === false) {
                throw new RuntimeException('CRM encryption failed');
            }
            $temporary = $this->directory.'/'.bin2hex(random_bytes(16)).'.tmp';
            $file = @fopen($temporary, 'x');
            if (! $file) {
                throw new RuntimeException('CRM storage unavailable');
            }
            try {
                chmod($temporary, 0600);
                $bytes = $nonce.$cipher.$tag;
                if (fwrite($file, $bytes) !== strlen($bytes) || ! fflush($file) || ! fsync($file)) {
                    throw new RuntimeException('CRM storage unavailable');
                }
            } finally {
                fclose($file);
            }
            if (! rename($temporary, $this->directory.'/'.$id.'.pending')) {
                throw new RuntimeException('CRM storage unavailable');
            }
            return $id;
        } finally {
            if ($temporary && is_file($temporary)) {
                unlink($temporary);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
