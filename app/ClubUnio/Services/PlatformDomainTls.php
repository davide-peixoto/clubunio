<?php

namespace App\ClubUnio\Services;

class PlatformDomainTls
{
    public function inspect(string $host): array
    {
        $socket = $this->connect($host);
        try {
            $parameters = stream_context_get_params($socket);
            $certificate = $parameters['options']['ssl']['peer_certificate'] ?? null;
            $parsed = $certificate ? openssl_x509_parse($certificate) : false;
            if (! $parsed || ($parsed['validTo_time_t'] ?? 0) <= time() || ($parsed['validFrom_time_t'] ?? PHP_INT_MAX) > time()) throw new \RuntimeException('tls_invalid');
            return ['valid_until' => gmdate('c', $parsed['validTo_time_t']), 'peer_fingerprint' => openssl_x509_fingerprint($certificate, 'sha256')];
        } finally { fclose($socket); }
    }

    public function bindingProof(string $host, object $plan): void
    {
        $socket = $this->connect($host);
        try {
            $nonce = bin2hex(random_bytes(16));
            stream_set_timeout($socket, 8);
            fwrite($socket, "GET /.well-known/clubunio-binding/".$plan->id.'?nonce='.$nonce." HTTP/1.1\r\nHost: ".$host."\r\nAccept: */*\r\nConnection: close\r\n\r\n");
            $headers = ''; $length = 0;
            while (($line = fgets($socket, 2048)) !== false) {
                $length += strlen($line);
                if ($length > 8192) throw new \RuntimeException('binding_pending');
                $headers .= $line;
                if ($line === "\r\n") break;
            }
            $expected = app(PlatformDomainProvisioning::class)->proof($plan,$nonce);
            if (! preg_match('/\AHTTP\/1\.[01] 204\b/', $headers)
                || ! preg_match('/\r\nX-ClubUnio-Binding-Proof:\s*([a-f0-9]{64})\s*\r\n/i', $headers, $match)
                || ! hash_equals($expected, $match[1])) throw new \RuntimeException('binding_pending');
        } finally { fclose($socket); }
    }

    private function connect(string $host)
    {
        $ip = app(PlatformDomainDns::class)->publicAddress($host);
        $target = str_contains($ip, ':') ? '['.$ip.']' : $ip;
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true,
            'allow_self_signed' => false, 'peer_name' => $host, 'SNI_enabled' => true,
            'SNI_server_name' => $host, 'capture_peer_cert' => true,
            'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT]]);
        $socket = @stream_socket_client('tls://'.$target.':443', $number, $error, 8, STREAM_CLIENT_CONNECT, $context);
        if (! $socket) throw new \RuntimeException('tls_unavailable');
        return $socket;
    }
}
