<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class CryptoService
{
    public function encrypt(string $plaintext, string $aad, int $keyVersion = 1): array
    {
        return $this->post('/internal/v1/encrypt', [
            'plaintext' => $plaintext,
            'aad' => $aad,
            'key_version' => $keyVersion,
        ]);
    }

    public function decrypt(array $payload): string
    {
        $result = $this->post('/internal/v1/decrypt', $payload);

        return (string) $result['plaintext'];
    }

    public function sha256(string $data): string
    {
        $result = $this->post('/internal/v1/hash/sha256', ['data' => $data]);

        return (string) $result['hex'];
    }

    private function post(string $path, array $payload): array
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($body === false) {
            throw new RuntimeException('Impossible d’encoder la requête cryptographique.');
        }

        $timestamp = (string) time();
        $requestId = (string) Str::uuid();
        $secret = config('services.crypto.hmac_key');

        if (! is_string($secret) || $secret === '') {
            throw new RuntimeException('La clé HMAC du service cryptographique n’est pas configurée.');
        }

        $paddedSecret = strtr($secret, '-_', '+/').str_repeat('=', (4 - strlen($secret) % 4) % 4);
        $decodedSecret = base64_decode($paddedSecret, true);
        if ($decodedSecret === false || strlen($decodedSecret) !== 32) {
            throw new RuntimeException('La clé HMAC doit être une chaîne base64url de 32 octets.');
        }

        $canonical = $timestamp.'.'.$requestId.'.'.$body;
        $signature = hash_hmac('sha256', $canonical, $decodedSecret);

        $response = $this->client()->withHeaders([
            'X-AgriCycle-Timestamp' => $timestamp,
            'X-AgriCycle-Request-ID' => $requestId,
            'X-AgriCycle-Signature' => $signature,
            'Content-Type' => 'application/json',
        ])->withBody($body, 'application/json')->post($path);

        $this->ensureSuccessful($response);

        return (array) $response->json();
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl((string) config('services.crypto.base_url'))
            ->acceptJson()
            ->asJson()
            ->connectTimeout((int) config('services.crypto.connect_timeout', 3))
            ->timeout((int) config('services.crypto.timeout', 10));
    }

    private function ensureSuccessful(Response $response): void
    {
        if (! $response->successful()) {
            $detail = $response->json('detail') ?? 'Erreur du service cryptographique.';
            throw new RuntimeException((string) $detail);
        }
    }
}
