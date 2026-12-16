<?php

namespace App\Console\Commands;

use App\Exceptions\BusinessRuleException;
use App\Models\Campaign;
use App\Models\CompostBatch;
use App\Models\User;
use App\Services\CompostService;
use Illuminate\Console\Command;
use Throwable;

class ConsumeCompostCommand extends Command
{
    protected $signature = 'agricycle:consume-compost {batch} {campaign} {user} {quantity} {--at=0 : instant de départ (timestamp)}';

    protected $description = 'Worker du test de concurrence : consomme du compost';

    protected $hidden = true;

    public function handle(CompostService $service): int
    {
        try {
            $batch = CompostBatch::findOrFail($this->argument('batch'));
            $campaign = Campaign::findOrFail($this->argument('campaign'));
            $user = User::findOrFail($this->argument('user'));

            // Tous les workers attendent le même "coup de pistolet" pour agir exactement en même temps
            $at = (float) $this->option('at');
            while ($at > 0 && microtime(true) < $at) {
                usleep(300);
            }

            $service->useCompost($batch, $campaign, (string) $this->argument('quantity'), $user, 'Test de concurrence');
            $this->line(json_encode(['ok' => true, 'message' => 'consommation acceptée'], JSON_UNESCAPED_UNICODE));
        } catch (BusinessRuleException $e) {
            $this->line(json_encode(['ok' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE));
        } catch (Throwable $e) {
            $this->line(json_encode(['ok' => false, 'error' => true, 'message' => class_basename($e).' : '.$e->getMessage()], JSON_UNESCAPED_UNICODE));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
