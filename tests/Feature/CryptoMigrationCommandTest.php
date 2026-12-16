<?php

namespace Tests\Feature;

use App\Models\Farm;
use App\Models\FinancialTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CryptoMigrationCommandTest extends TestCase
{
    use RefreshDatabase;

    private function transaction(): FinancialTransaction
    {
        $farm = Farm::create(['name' => 'Ferme migration', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $user = User::factory()->create();
        $farm->users()->attach($user->id, ['role' => 'manager', 'status' => 'active']);

        return FinancialTransaction::create([
            'farm_id' => $farm->id,
            'created_by' => $user->id,
            'transaction_type' => 'income',
            'category' => 'Vente',
            'amount' => '100.00',
            'currency' => 'MGA',
            'description' => 'Description historique',
            'transaction_date' => '2026-10-01',
        ]);
    }

    public function test_dry_run_does_not_change_plain_description(): void
    {
        $transaction = $this->transaction();

        $this->artisan('agricycle:crypto-migrate-financial-descriptions', ['--dry-run' => true, '--limit' => 10])
            ->assertSuccessful();

        $this->assertSame('Description historique', $transaction->fresh()->getRawOriginal('description'));
    }

    public function test_migration_encrypts_description_and_clears_plain_value(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8001/internal/v1/encrypt' => Http::response([
                'ciphertext' => base64_encode('ciphertext'),
                'nonce' => base64_encode('123456789012'),
                'key_version' => 1,
                'algorithm' => 'AES-128-GCM',
                'aad' => 'financial_transaction:1:description',
            ], 200),
            'http://127.0.0.1:8001/internal/v1/hash/sha256' => Http::response([
                'algorithm' => 'SHA-256',
                'hex' => hash('sha256', 'Description historique'),
            ], 200),
        ]);

        config()->set('services.crypto.base_url', 'http://127.0.0.1:8001');
        config()->set('services.crypto.hmac_key', rtrim(strtr(base64_encode(str_repeat('H', 32)), '+/', '-_'), '='));

        $transaction = $this->transaction();

        $this->artisan('agricycle:crypto-migrate-financial-descriptions', ['--limit' => 10])
            ->assertSuccessful();

        $fresh = $transaction->fresh();
        $this->assertNull($fresh->getRawOriginal('description'));
        $this->assertNotNull($fresh->description_ciphertext);
        $this->assertSame('AES-128-GCM', $fresh->description_algorithm);
        $this->assertSame(64, strlen($fresh->description_sha256));
    }
}
