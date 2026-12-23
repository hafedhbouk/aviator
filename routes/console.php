<?php

use App\Domain\Administration\BackupAlert;
use App\Domain\Administration\LogPurge;
use App\Domain\Administration\StorageSpaceAlert;
use App\Domain\Availability\Actions\CloseReservation;
use App\Domain\Fines\FineAlerts;
use App\Domain\Fleet\Alerts\DueDateAlerts;
use App\Domain\Fleet\ReservedStatusSync;
use App\Domain\Fleet\StatusConsistencyCheck;
use App\Domain\Maintenance\IncidentReminders;
use App\Domain\Notifications\CustomerRentalNotices;
use App\Domain\Notifications\DailyReservationsAlert;
use App\Domain\Rental\Alerts\LateReturnAlerts;
use App\Domain\Site\SiteMessagePurge;
use App\Domain\Statistics\MonthlyVehicleKpis;
use App\Support\Scheduling\QueueDrainer;
use App\Support\Scheduling\SchedulerHeartbeat;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Planificateur (un seul cron : * * * * * php artisan schedule:run)
|--------------------------------------------------------------------------
|
| D15 : toutes les tâches sont déclarées par Schedule::call() ou Schedule::job()
|       et s'exécutent dans le processus du planificateur, jamais par
|       Schedule::command(), qui lance un sous-processus PHP (proc_open, D14).
| D20 : un cron toutes les 5 minutes doit suffire. Toute tâche est idempotente
|       et calée sur des minutes multiples de 5 (:00, :05…) ; un test le vérifie.
| Ordre : les tâches rapides d'abord, le traitement de la file (jusqu'à 50 s) en dernier.
|
*/

Schedule::call(fn (SchedulerHeartbeat $heartbeat) => $heartbeat->beat())
    ->name('scheduler-heartbeat')
    ->everyMinute();

// Statut des véhicules selon leurs documents obligatoires (B-09, lot L5 ; fleet:check-status).
Schedule::call(fn (StatusConsistencyCheck $check) => $check->run())
    ->name('fleet-check-status')
    ->dailyAt('06:00');

// Alertes avant échéance : assurance, visite technique, fin de leasing (B-07, B-13, lot L7).
Schedule::call(fn (DueDateAlerts $alerts) => $alerts->run())
    ->name('fleet-alerts')
    ->dailyAt('06:05');

// Relance de l'assureur d'un sinistre sans nouvelle (avenant « Évolutions du parc », E5, Q139).
Schedule::call(fn (IncidentReminders $reminders) => $reminders->run())
    ->name('incident-reminders')
    ->dailyAt('06:10');

// Alerte avant l'échéance de paiement d'une amende (avenant « Évolutions du parc », E6, Q140).
Schedule::call(fn (FineAlerts $alerts) => $alerts->run())
    ->name('fine-alerts')
    ->dailyAt('06:15');

// Expiration des brouillons et réservations en attente (C-09, lot L11).
Schedule::call(fn (CloseReservation $reservations) => $reservations->expireDue())
    ->name('reservations-expire')
    ->everyFiveMinutes();

// Statut « Réservé » avant le départ (Q28, lot L11).
Schedule::call(fn (ReservedStatusSync $reserved) => $reserved->syncAll())
    ->name('fleet-reserved-window')
    ->hourly();

// Retards de restitution (A-09, phase 5, lot L12) : une alerte par échéance dépassée.
Schedule::call(fn (LateReturnAlerts $alerts) => $alerts->run())
    ->name('contracts-late-returns')
    ->everyFifteenMinutes();

// « Départs et retours du jour à préparer » aux agences (phase 9, D88).
Schedule::call(fn (DailyReservationsAlert $alert) => $alert->run())
    ->name('daily-reservations')
    ->dailyAt('07:00');

// Rappels au client la veille du départ et du retour (L-20, D120) : toutes les heures, à
// partir de l'heure réglée (online.reminder_hour, Q122) ; un rappel par document et par compte.
Schedule::call(fn (CustomerRentalNotices $notices) => $notices->remindTomorrow())
    ->name('customer-reminders')
    ->hourly();

// Agrégat des statistiques (phase 9, D79) : mois marqués, mois en cours et précédent.
Schedule::call(fn (MonthlyVehicleKpis $kpis) => $kpis->recomputeDirty())
    ->name('stats-kpis')
    ->dailyAt('02:30');

// Purge des journaux (Q77, D91) : sans effet tant que les durées sont vides.
Schedule::call(fn (LogPurge $purge) => $purge->run())
    ->name('logs-purge')
    ->dailyAt('03:15');

// Alerte d'espace de stockage (Q68, D94) : sans effet tant que le quota est vide (Q108).
Schedule::call(fn (StorageSpaceAlert $alert) => $alert->run())
    ->name('storage-alert')
    ->dailyAt('03:20');

// Messages des visiteurs du site public au-delà de leur durée de conservation (D128, Q124).
Schedule::call(fn (SiteMessagePurge $purge) => $purge->run())
    ->name('site-messages-purge')
    ->dailyAt('03:25');

// Sauvegarde manquante (D101) : la sauvegarde tourne à 01:30 (cron de cPanel, scripts/backup.sh) ;
// contrôle à 08:00, une alerte par épisode.
Schedule::call(fn (BackupAlert $alert) => $alert->run())
    ->name('backup-alert')
    ->dailyAt('08:00');

Schedule::call(fn (QueueDrainer $drainer) => $drainer->drain())
    ->name('queue-worker')
    ->everyMinute()
    // Verrou anti-chevauchement, libéré au plus tard après 5 minutes si le passage est interrompu.
    ->withoutOverlapping(5);
