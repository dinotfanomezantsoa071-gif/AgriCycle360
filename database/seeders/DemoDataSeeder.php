<?php

namespace Database\Seeders;

use App\Enums\MovementType;
use App\Enums\TransactionType;
use App\Models\Activity;
use App\Models\Campaign;
use App\Models\CropRotationRule;
use App\Models\Farm;
use App\Models\ProductionOutput;
use App\Models\ProductionUnit;
use App\Models\StockItem;
use App\Models\User;
use App\Services\CompostService;
use App\Services\FinanceService;
use App\Services\StockService;
use Illuminate\Database\Seeder;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $farm = Farm::where('name', 'Ferme A')->firstOrFail();
        $manager = User::where('email', 'dinot@agricycle.test')->firstOrFail();
        $agent = User::where('email', 'rina@agricycle.test')->firstOrFail();

        $stock = app(StockService::class);
        $compost = app(CompostService::class);
        $finance = app(FinanceService::class);

        // ---------- Unités de production ----------
        $unit = fn (string $code, string $name, string $type, string $cap, string $capUnit) => ProductionUnit::create([
            'farm_id' => $farm->id, 'code' => $code, 'name' => $name, 'unit_type' => $type,
            'capacity_value' => $cap, 'capacity_unit' => $capUnit, 'status' => 'active',
        ]);
        $par1 = $unit('PAR-001', 'Parcelle tomates', 'plot', '0.50', 'ha');
        $par2 = $unit('PAR-002', 'Parcelle salades', 'plot', '0.30', 'ha');
        $par3 = $unit('PAR-003', 'Parcelle choux', 'plot', '0.40', 'ha');
        $pou1 = $unit('POU-001', 'Poulailler principal', 'poultry_house', '500', 'poules');

        // ---------- Campagnes ----------
        $campaign = fn ($u, string $name, string $prod, ?string $family, $start, $end, string $status, $endDate = null) => Campaign::create([
            'farm_id' => $farm->id, 'production_unit_id' => $u->id, 'name' => $name, 'production_name' => $prod,
            'crop_family' => $family, 'start_date' => $start->toDateString(), 'expected_end_date' => $end->toDateString(),
            'end_date' => $endDate?->toDateString(), 'status' => $status, 'created_by' => $manager->id,
        ]);
        $campaign($par1, 'Haricot (saison précédente)', 'Haricot', 'Fabacées', now()->subDays(300), now()->subDays(170), 'completed', now()->subDays(170));
        $tomates = $campaign($par1, 'Tomate saison 2026', 'Tomate', 'Solanacées', now()->subDays(80), now()->addDays(25), 'in_progress');
        $salades = $campaign($par2, 'Salade saison 2026', 'Salade', 'Astéracées', now()->subDays(45), now()->addDays(15), 'in_progress');
        $campaign($par3, 'Chou saison 2026', 'Chou', 'Brassicacées', now()->subDays(30), now()->addDays(75), 'in_progress');
        $poules = $campaign($pou1, 'Poules pondeuses 2026', 'Oeufs', null, now()->subDays(200), now()->addDays(165), 'in_progress');

        // ---------- Règles de rotation ----------
        CropRotationRule::create(['farm_id' => $farm->id, 'previous_family' => 'Solanacées', 'next_family' => 'Solanacées',
            'minimum_interval_days' => 365, 'severity' => 'high', 'is_blocking' => true, 'is_active' => true]);
        CropRotationRule::create(['farm_id' => $farm->id, 'previous_family' => 'Brassicacées', 'next_family' => 'Brassicacées',
            'minimum_interval_days' => 180, 'severity' => 'medium', 'is_blocking' => false, 'is_active' => true]);

        // ---------- Stocks (entrées initiales tracées) ----------
        $makeItem = function (string $sku, string $name, string $category, string $qty, string $threshold) use ($farm, $stock, $manager) {
            $item = StockItem::create([
                'farm_id' => $farm->id, 'sku' => $sku, 'name' => $name, 'category' => $category, 'unit' => 'kg',
                'current_quantity' => '0', 'minimum_threshold' => $threshold, 'status' => 'active',
            ]);
            $stock->record($item, MovementType::Initial, $qty, $manager, notes: 'Stock initial');

            return $item->fresh();
        };
        $makeItem('ENG-NPK', 'Engrais NPK', 'fertilizer', '120', '50');
        $makeItem('SEM-TOM', 'Semences de tomate', 'seed', '3', '5');          // sous le seuil : alerte
        $makeItem('ALI-PON', 'Aliment pondeuses', 'animal_feed', '800', '300');
        $fumier = $makeItem('DEC-FUM', 'Fumier de volaille', 'organic_waste', '300', '100');
        $feuilles = $makeItem('DEC-FEU', 'Feuilles mortes', 'organic_waste', '120', '50');

        // ---------- Compost : lot 1 validé et utilisé (75 kg - 20 kg = 55 kg) ----------
        $lot1 = $compost->create($farm, $agent, 'COM-2026-001', now()->subDays(75), now()->subDays(20), '75', [
            ['material_name' => 'Fumier de volaille', 'quantity' => '40', 'unit' => 'kg', 'stock_item_id' => $fumier->id],
            ['material_name' => 'Feuilles mortes', 'quantity' => '25', 'unit' => 'kg', 'stock_item_id' => $feuilles->id],
            ['material_name' => 'Résidus végétaux', 'quantity' => '15', 'unit' => 'kg'],
        ]);
        $compost->recordCheck($lot1, $agent, ['result' => 'continue', 'temperature_c' => '58', 'humidity_pct' => '62', 'ph' => '6.8', 'checked_at' => now()->subDays(50)]);
        $compost->recordCheck($lot1, $agent, ['result' => 'continue', 'temperature_c' => '46', 'humidity_pct' => '55', 'ph' => '7.0', 'checked_at' => now()->subDays(30)]);
        $compost->markAsToCheck($lot1);
        $compost->recordCheck($lot1, $agent, ['result' => 'accepted', 'temperature_c' => '30', 'humidity_pct' => '45', 'ph' => '7.1',
            'observation' => 'Aspect homogène, odeur de terre.', 'checked_at' => now()->subDays(3)]);
        $compost->approve($lot1, $manager);
        $compost->useCompost($lot1, $tomates, '20', $agent, 'Fertilisation des tomates');

        // ---------- Lot 2 : à contrôler, en attente de validation du responsable ----------
        $lot2 = $compost->create($farm, $agent, 'COM-2026-002', now()->subDays(45), now()->subDays(2), '120', [
            ['material_name' => 'Fumier de volaille', 'quantity' => '60', 'unit' => 'kg', 'stock_item_id' => $fumier->id],
            ['material_name' => 'Feuilles mortes', 'quantity' => '40', 'unit' => 'kg', 'stock_item_id' => $feuilles->id],
            ['material_name' => 'Résidus végétaux', 'quantity' => '20', 'unit' => 'kg'],
        ]);
        $compost->markAsToCheck($lot2);
        $compost->recordCheck($lot2, $agent, ['result' => 'to_verify', 'temperature_c' => '42', 'humidity_pct' => '52', 'ph' => '7.6',
            'observation' => 'Température encore élevée : à surveiller.']);

        // ---------- Lot 3 : en maturation ----------
        $lot3 = $compost->create($farm, $agent, 'COM-2026-003', now()->subDays(10), now()->addDays(35), '90', [
            ['material_name' => 'Fumier de volaille', 'quantity' => '50', 'unit' => 'kg', 'stock_item_id' => $fumier->id],
            ['material_name' => 'Résidus végétaux', 'quantity' => '40', 'unit' => 'kg'],
        ]);
        $compost->recordCheck($lot3, $agent, ['result' => 'continue', 'temperature_c' => '58', 'humidity_pct' => '62', 'ph' => '6.8']);

        // ---------- Récoltes et activités ----------
        $output = fn ($c, string $name, string $qty, string $unit, int $daysAgo) => ProductionOutput::create([
            'farm_id' => $farm->id, 'campaign_id' => $c->id, 'recorded_by' => $agent->id,
            'product_name' => $name, 'quantity' => $qty, 'unit' => $unit, 'produced_at' => now()->subDays($daysAgo)->toDateString(),
        ]);
        $output($tomates, 'Tomates', '150', 'kg', 12);
        $output($salades, 'Salades', '80', 'kg', 6);
        $output($poules, 'Oeufs', '1250', 'pièces', 2);

        $activity = fn ($c, string $type, string $desc, int $daysAgo, string $cost) => Activity::create([
            'farm_id' => $farm->id, 'campaign_id' => $c->id, 'performed_by' => $agent->id,
            'activity_type' => $type, 'description' => $desc, 'activity_date' => now()->subDays($daysAgo), 'cost' => $cost,
        ]);
        $activity($tomates, 'Fertilisation', 'Apport de compost COM-2026-001 (20 kg)', 3, '0');
        $activity($tomates, 'Irrigation', 'Arrosage de la parcelle', 1, '5000');
        $activity($salades, 'Traitement', 'Traitement biologique préventif', 8, '12000');

        // ---------- Finances (recettes 980 000 - dépenses 520 000 = marge 460 000 Ar) ----------
        $money = fn (TransactionType $t, string $cat, string $amount, int $daysAgo, ?Campaign $c = null) => $finance->record($farm, $manager, $t, $cat, $amount, now()->subDays($daysAgo), $c);
        $money(TransactionType::Income, 'Vente de tomates', '500000', 12, $tomates);
        $money(TransactionType::Income, "Vente d'oeufs", '300000', 5, $poules);
        $money(TransactionType::Income, 'Vente de salades', '180000', 6, $salades);
        $money(TransactionType::Expense, 'Achat de semences', '100000', 70, $tomates);
        $money(TransactionType::Expense, 'Transport', '50000', 12, $tomates);
        $money(TransactionType::Expense, 'Aliment volailles', '220000', 20, $poules);
        $money(TransactionType::Expense, "Main d'oeuvre", '150000', 15);
    }
}
