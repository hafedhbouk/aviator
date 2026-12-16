<?php

/*
 * Processus PHP distinct, lancé par OnlineReservationConcurrencyTest (scénario 17) : sa
 * propre application Laravel, sa propre connexion MariaDB à aviator_test. Réserve en ligne
 * par PlaceOnlineReservation, comme l'espace client, et affiche le résultat en JSON sur sa
 * dernière ligne.
 *
 * Usage : php online_reservation_worker.php <compte client> <agence (code)> <catégorie (code)> <départ> <retour>
 *   départ et retour au format de la recherche (AAAA-MM-JJTHH:MM).
 */

use App\Domain\CustomerPortal\Booking\Exceptions\CategoryUnavailable;
use App\Domain\CustomerPortal\Booking\OnlineBooking;
use App\Domain\CustomerPortal\Booking\PlaceOnlineReservation;
use App\Models\CustomerAccount;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $accountId, $agency, $category, $startsAt, $endsAt] = $argv;

$account = CustomerAccount::query()->findOrFail((int) $accountId);

try {
    $criteria = $app->make(OnlineBooking::class)->criteria(['agence' => $agency, 'depart' => $startsAt, 'retour' => $endsAt]);
    $result = $app->make(PlaceOnlineReservation::class)->handle($account, $criteria, $category, []);

    echo json_encode(['ok' => true, 'number' => $result->number, 'outcome' => $result->outcome->value], JSON_THROW_ON_ERROR), PHP_EOL;
} catch (CategoryUnavailable $exception) {
    echo json_encode(['ok' => false, 'error' => $exception->getMessage()], JSON_THROW_ON_ERROR), PHP_EOL;
}
