<?php

namespace App\Models;

use App\Enums\TransactionType;
use App\Models\Concerns\BelongsToFarm;
use App\Services\CryptoService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialTransaction extends Model
{
    use BelongsToFarm;

    protected $fillable = [
        'farm_id', 'campaign_id', 'created_by', 'transaction_type', 'category',
        'amount', 'currency', 'description', 'transaction_date',
        'description_ciphertext', 'description_nonce', 'description_key_version',
        'description_algorithm', 'description_aad', 'description_sha256',
    ];

    protected function casts(): array
    {
        return [
            'transaction_type' => TransactionType::class,
            'amount' => 'decimal:2',
            'transaction_date' => 'date',
        ];
    }

    public function getDescriptionAttribute(?string $value): ?string
    {
        if ($this->description_ciphertext === null) {
            return $value;
        }

        $plaintext = app(CryptoService::class)->decrypt([
            'ciphertext' => $this->description_ciphertext,
            'nonce' => $this->description_nonce,
            'aad' => $this->description_aad,
            'key_version' => $this->description_key_version,
        ]);

        $expectedFingerprint = $this->description_sha256;
        if ($expectedFingerprint !== null && hash('sha256', $plaintext) !== $expectedFingerprint) {
            throw new \RuntimeException('Empreinte SHA-256 de la description invalide.');
        }

        return $plaintext;
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
