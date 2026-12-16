<?php

namespace Tests\Feature;

use App\Enums\CompostStatus;
use App\Enums\MovementType;
use App\Jobs\CheckCompostMaturityJob;
use App\Models\CompostBatch;
use App\Models\Farm;
use App\Models\StockItem;
use App\Models\User;
use App\Notifications\CompostBatchToCheckNotification;
use App\Notifications\LowStockNotification;
use App\Services\CompostService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CompostAutomationTest extends TestCase
{
    use RefreshDatabase;

    private CompostService $compost;

    private StockService $stock;

    private Farm $farm;

    private User $manager;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = new StockService;
        $this->compost = new CompostService($this->stock);
        $this->farm = Farm::create(['name' => 'Ferme A', 'location' => 'Tana', 'farm_type' => 'mixed']);
        $this->manager = $this->member('manager');
        $this->agent = $this->member('agent');
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $this->farm->users()->attach($user->id, ['role' => $role, 'status' => 'active']);

        return $user;
    }

    private function newBatch(bool $mature): CompostBatch
    {
        return $this->compost->create(
            $this->farm, $this->agent, 'COM-'.uniqid(),
            now()->subDays(40), $mature ? now()->subDay() : now()->addDays(10), '75',
        );
    }

    public function test_managers_are_notified_when_a_batch_needs_checking_but_not_agents(): void
    {
        Notification::fake();
        $batch = $this->newBatch(true);

        $this->compost->markAsToCheck($batch);

        Notification::assertSentTo($this->manager, CompostBatchToCheckNotification::class);
        Notification::assertNotSentTo($this->agent, CompostBatchToCheckNotification::class);
    }

    public function test_nobody_is_notified_before_maturity(): void
    {
        Notification::fake();
        $batch = $this->newBatch(false);

        $this->compost->markAsToCheck($batch);

        Notification::assertNothingSent();
    }

    public function test_daily_job_only_moves_mature_batches(): void
    {
        Notification::fake();
        $mature = $this->newBatch(true);
        $young = $this->newBatch(false);

        CheckCompostMaturityJob::dispatchSync();

        $this->assertSame(CompostStatus::ToCheck, $mature->fresh()->status);
        $this->assertSame(CompostStatus::Maturing, $young->fresh()->status);
    }

    public function test_low_stock_alert_is_sent_once_when_crossing_the_threshold(): void
    {
        Notification::fake();
        $item = StockItem::create([
            'farm_id' => $this->farm->id, 'sku' => 'ENG-1', 'name' => 'Engrais',
            'category' => 'fertilizer', 'unit' => 'kg',
            'current_quantity' => '15', 'minimum_threshold' => '10',
        ]);

        $this->stock->record($item, MovementType::Consumption, '10', $this->agent); // 15 -> 5 : seuil franchi
        $this->stock->record($item, MovementType::Consumption, '2', $this->agent);  // 5 -> 3 : déjà sous le seuil

        Notification::assertSentToTimes($this->manager, LowStockNotification::class, 1);
    }

    public function test_approval_is_written_in_the_audit_log(): void
    {
        Notification::fake();
        $batch = $this->newBatch(true);
        $this->compost->markAsToCheck($batch);
        $this->compost->recordCheck($batch, $this->agent, ['result' => 'accepted', 'ph' => '7']);

        $this->compost->approve($batch, $this->manager);

        $this->assertDatabaseHas('audit_logs', [
            'farm_id' => $this->farm->id,
            'actor_user_id' => $this->manager->id,
            'action' => 'compost.approved',
            'entity_type' => 'compost_batch',
            'entity_id' => (string) $batch->id,
        ]);
    }
}
