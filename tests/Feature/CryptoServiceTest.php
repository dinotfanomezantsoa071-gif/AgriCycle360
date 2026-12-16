<?php

namespace Tests\Feature;

use App\Enums\TransactionType;
use App\Models\Farm;
use App\Models\User;
use App\Services\CryptoService;
use App\Services\FinanceService;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class CryptoServiceTest extends TestCase
{
    public function test_encrypts_a_field_through_the_internal_service(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8001/internal/v1/encrypt' => Http::response([
                'ciphertext' => 'Y2lwaGVydGV4dA',
                'nonce' => 'bm9uY2U',
                'key_version' => 1,
                'algorithm' => 'AES-128-GCM',
                'aad' => 'financial_transaction:42:description',
            ], 200),
        ]);

        config()->set('services.crypto.base_url', 'http://127.0.0.1:8001');
        config()->set('services.crypto.hmac_key', rtrim(strtr(base64_encode(str_repeat('H', 32)), '+/', '-_'), '='));

        $result = app(CryptoService::class)->encrypt(
            'Transaction sensible',
            'financial_transaction:42:description',
        );

        $this->assertSame('AES-128-GCM', $result['algorithm']);
        $this->assertSame(1, $result['key_version']);
        Http::assertSent(function ($request): bool {
            return $request->url() === 'http://127.0.0.1:8001/internal/v1/encrypt'
                && $request->hasHeader('X-AgriCycle-Timestamp')
                && $request->hasHeader('X-AgriCycle-Request-ID')
                && $request->hasHeader('X-AgriCycle-Signature');
        });
    }

    public function test_hashes_data_with_sha256(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8001/internal/v1/hash/sha256' => Http::response([
                'algorithm' => 'SHA-256',
                'hex' => str_repeat('a', 64),
            ], 200),
        ]);

        config()->set('services.crypto.base_url', 'http://127.0.0.1:8001');
        config()->set('services.crypto.hmac_key', rtrim(strtr(base64_encode(str_repeat('H', 32)), '+/', '-_'), '='));

        $result = app(CryptoService::class)->sha256('document.pdf');

        $this->assertSame(str_repeat('a', 64), $result);
    }

    public function test_finance_description_is_encrypted_and_cleared_from_plain_column(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8001/internal/v1/encrypt' => function ($request) {
                $payload = $request->data();

                return Http::response([
                    'ciphertext' => base64_encode('ciphertext'),
                    'nonce' => base64_encode('123456789012'),
                    'key_version' => 1,
                    'algorithm' => 'AES-128-GCM',
                    'aad' => $payload['aad'],
                ], 200);
            },
            'http://127.0.0.1:8001/internal/v1/hash/sha256' => Http::response([
                'algorithm' => 'SHA-256',
                'hex' => hash('sha256', 'Saison 2026'),
            ], 200),
        ]);

        config()->set('services.crypto.base_url', 'http://127.0.0.1:8001');
        config()->set('services.crypto.hmac_key', rtrim(strtr(base64_encode(str_repeat('H', 32)), '+/', '-_'), '='));

        $farm = Farm::create(['name' => 'Ferme crypto', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $manager = User::factory()->create();
        $farm->users()->attach($manager->id, ['role' => 'manager', 'status' => 'active']);

        $transaction = app(FinanceService::class)->record(
            $farm,
            $manager,
            TransactionType::Income,
            'Vente',
            '100.00',
            '2026-10-01',
            null,
            'Saison 2026',
        );

        $this->assertNull($transaction->getRawOriginal('description'));
        $this->assertNotNull($transaction->description_ciphertext);
        $this->assertSame('AES-128-GCM', $transaction->description_algorithm);
        $this->assertSame(1, $transaction->description_key_version);
        $this->assertSame(hash('sha256', 'Saison 2026'), $transaction->description_sha256);
    }

    public function test_rejects_missing_hmac_configuration(): void
    {
        config()->set('services.crypto.hmac_key', null);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('n’est pas configurée');

        app(CryptoService::class)->sha256('document.pdf');
    }

    public function test_propagates_a_crypto_service_error(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8001/internal/v1/encrypt' => Http::response([
                'detail' => 'Authenticité ou intégrité invalide.',
            ], 400),
        ]);

        config()->set('services.crypto.base_url', 'http://127.0.0.1:8001');
        config()->set('services.crypto.hmac_key', rtrim(strtr(base64_encode(str_repeat('H', 32)), '+/', '-_'), '='));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Authenticité ou intégrité invalide');

        app(CryptoService::class)->encrypt('texte', 'champ:1');
    }
}
