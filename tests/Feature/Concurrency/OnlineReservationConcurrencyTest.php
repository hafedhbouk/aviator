<?php

use App\Domain\Availability\Actions\SaveReservation;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Support\Authorization\Role;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/*
 * Scénario 17 (RG-02, RG-18, D114, phase 11 lot L8) : une réservation en ligne et une
 * réservation au comptoir sur la dernière voiture d'une catégorie, au même moment, par des
 * processus PHP distincts. Un seul gagnant, sous le verrou de la catégorie ; la demande en
 * ligne en attente retient la capacité comme une réservation confirmée.
 */

uses(DatabaseTruncation::class);

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }

    foreach (['jobs', 'notifications', 'vehicle_blocks', 'reservation_options', 'reservations', 'sequences', 'vehicle_status_logs',
        'vehicle_documents', 'vehicles', 'rate_plan_lines', 'rate_plans', 'seasons', 'named_locks', 'customer_accounts', 'customers',
        'activity_log', 'model_has_roles', 'users', 'vehicle_categories', 'agencies'] as $table) {
        DB::table($table)->delete();
    }
});

beforeEach(function () {
    customersFoundByAllUsers();

    $admin = userWithProfile(Role::Admin);
    $this->agency = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->agency->id]);
    $this->category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine', 'is_active' => true]);
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2030', 'starts_on' => '2030-01-01', 'ends_on' => '2030-12-31'], $admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $this->category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2030-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], $admin);

    $vehicle = Vehicle::factory()->create(['agency_id' => $this->agency->id, 'vehicle_category_id' => $this->category->id]);
    foreach (['insurance', 'technical_inspection'] as $type) {
        VehicleDocument::query()->create(['vehicle_id' => $vehicle->id, 'type' => $type, 'valid_from' => '2030-01-01', 'valid_until' => '2030-12-31']);
    }

    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->agency->id]);
    $this->account = CustomerAccount::factory()->create(['email_verified_at' => now()]);
});

function onlineWorker(string $from = '2030-06-10T09:00', string $to = '2030-06-13T09:00'): Process
{
    $process = new Process(
        [PHP_BINARY, base_path('tests/Support/online_reservation_worker.php'), (string) test()->account->id, 'SOU', 'CIT', $from, $to],
        base_path(), ['APP_ENV' => 'testing'], null, 120,
    );
    $process->start();

    return $process;
}

function onlineCounterWorker(string $from = '2030-06-10 09:00', string $to = '2030-06-13 09:00'): Process
{
    $process = new Process(
        [PHP_BINARY, base_path('tests/Support/reservation_worker.php'), (string) test()->agent->id, (string) test()->customer->id,
            (string) test()->agency->id, (string) test()->category->id, 'none', $from, $to, 'new', '0'],
        base_path(), ['APP_ENV' => 'testing'], null, 120,
    );
    $process->start();

    return $process;
}

/**
 * @return array{ok: bool, number?: string, outcome?: string, error?: string}
 */
function onlineWorkerResult(Process $process): array
{
    $process->wait();

    expect($process->isSuccessful())->toBeTrue('Processus en échec : '.$process->getErrorOutput().$process->getOutput());

    $lines = array_values(array_filter(explode("\n", trim($process->getOutput()))));

    /** @var array{ok: bool, number?: string, outcome?: string, error?: string} */
    return json_decode((string) end($lines), true, flags: JSON_THROW_ON_ERROR);
}

it('ne laisse qu\'un gagnant entre la réservation en ligne et celle du comptoir (scénario 17)', function () {
    $results = array_map(onlineWorkerResult(...), [onlineWorker(), onlineCounterWorker()]);

    $winners = array_values(array_filter($results, fn (array $result): bool => $result['ok']));

    expect($winners)->toHaveCount(1)
        ->and(Reservation::query()->withoutGlobalScopes()->whereIn('status', ['pending', 'confirmed'])->count())->toBe(1);

    $online = Reservation::query()->withoutGlobalScopes()->where('channel', SaveReservation::CHANNEL_ONLINE)->first();
    if ($results[0]['ok']) {
        expect($online?->status->value)->toBe('pending')->and($results[1]['error'] ?? '')->toContain('Plus aucun véhicule');
    } else {
        // Perdue avant le verrou (devis) ou sous le verrou (réservation) : même issue pour le client.
        expect($online)->toBeNull()->and($results[0]['error'] ?? '')->toMatch('/plus disponible|vient d\'être réservée/');
    }
});

it('ne laisse qu\'une demande en ligne passer quand deux clients visent la dernière voiture', function () {
    $other = test()->account;
    $results = [onlineWorker()];
    test()->account = CustomerAccount::factory()->create(['email_verified_at' => now()]);
    $results[] = onlineWorker();
    test()->account = $other;

    $results = array_map(onlineWorkerResult(...), $results);

    expect(count(array_filter($results, fn (array $result): bool => $result['ok'])))->toBe(1)
        ->and(Reservation::query()->withoutGlobalScopes()->count())->toBe(1);
});
