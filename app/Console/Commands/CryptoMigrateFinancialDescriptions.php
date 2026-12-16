<?php

namespace App\Console\Commands;

use App\Models\FinancialTransaction;
use App\Services\CryptoService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('agricycle:crypto-migrate-financial-descriptions {--dry-run : Ne modifie aucune donnée} {--limit=500 : Nombre maximum de transactions}')]
#[Description('Chiffre les descriptions financières existantes encore stockées en clair')]
class CryptoMigrateFinancialDescriptions extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(CryptoService $crypto): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $dryRun = (bool) $this->option('dry-run');

        $transactions = FinancialTransaction::query()
            ->whereNull('description_ciphertext')
            ->whereNotNull('description')
            ->where('description', '!=', '')
            ->limit($limit)
            ->get();

        $this->info(($dryRun ? 'Simulation' : 'Migration')." : {$transactions->count()} description(s) trouvée(s).");

        if ($dryRun) {
            return self::SUCCESS;
        }

        $migrated = 0;

        foreach ($transactions as $transaction) {
            $plaintext = (string) $transaction->getRawOriginal('description');
            $aad = "financial_transaction:{$transaction->id}:description";
            $encrypted = $crypto->encrypt($plaintext, $aad);

            $transaction->update([
                'description' => null,
                'description_ciphertext' => $encrypted['ciphertext'],
                'description_nonce' => $encrypted['nonce'],
                'description_key_version' => $encrypted['key_version'],
                'description_algorithm' => $encrypted['algorithm'],
                'description_aad' => $aad,
                'description_sha256' => $crypto->sha256($plaintext),
            ]);

            $migrated++;
        }

        $this->info("{$migrated} description(s) migrée(s).");

        return self::SUCCESS;
    }
}
