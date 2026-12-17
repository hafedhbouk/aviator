<?php

namespace App\Providers;

use App\Domain\Billing\ElectronicInvoicing\DisabledProvider;
use App\Domain\Billing\ElectronicInvoicing\ElectronicInvoicingProvider;
use App\Domain\Migration\MigrationHandlers;
use App\Domain\Migration\Types\ActiveContractMigration;
use App\Domain\Migration\Types\DepositMigration;
use App\Domain\Migration\Types\FinancingMigration;
use App\Domain\Migration\Types\ReceivableMigration;
use App\Domain\Migration\Types\VehicleMigration;
use App\Domain\Statistics\KpiDirtyMarker;
use App\Filament\FrenchTexts;
use App\Models\User;
use App\Policies\ActivityPolicy;
use App\Support\Audit\RecordActivityOrigin;
use App\Support\Audit\RecordAuthenticationEvents;
use App\Support\Client\ClientRateLimits;
use App\Support\Privacy\BlindIndex;
use Filament\Notifications\Livewire\Notifications;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\VerticalAlignment;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;
use Spatie\Activitylog\Models\Activity;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(
            BlindIndex::class,
            fn (): BlindIndex => new BlindIndex((string) config('aviator.blind_index_key'))
        );

        // Facturation électronique (E13) : fournisseur désactivé tant qu'aucun connecteur n'est livré.
        $this->app->bind(ElectronicInvoicingProvider::class, fn (): ElectronicInvoicingProvider => match (config('aviator.electronic_invoicing.provider')) {
            DisabledProvider::KEY => new DisabledProvider,
            default => throw new InvalidArgumentException('Fournisseur de facturation électronique inconnu : seul « disabled » existe (E13).'),
        });

        // Reprise des données (phase 10, D95) : un traitement par type, ajouté lot par lot.
        // Nouvelle instance à chaque résolution : les correspondances (agences, catégories,
        // fournisseurs) sont relues pour chaque fichier.
        $this->app->bind(MigrationHandlers::class, fn (Application $app): MigrationHandlers => new MigrationHandlers([
            $app->make(VehicleMigration::class),
            $app->make(FinancingMigration::class),
            $app->make(ActiveContractMigration::class),
            $app->make(DepositMigration::class),
            $app->make(ReceivableMigration::class),
        ]));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Toasts en bas au centre (docs/ui/02-composants.md §2, x-av.toast).
        Notifications::alignment(Alignment::Center);
        Notifications::verticalAlignment(VerticalAlignment::End);

        // Titres et messages génériques de Filament accordés en français.
        FrenchTexts::register();

        // D79 : chaque écriture qui alimente un indicateur marque les mois de l'agrégat à recalculer.
        KpiDirtyMarker::register();

        // D19 : règles locales de mot de passe, sans vérification en ligne (pas d'uncompromised()).
        Password::defaults(fn (): Password => Password::min(12)
            ->max(128)
            ->letters()
            ->mixedCase()
            ->numbers()
            ->symbols());

        // HTTPS obligatoire en recette et en production (§6.2 du cahier).
        // Cookie de session marqué Secure sans dépendre d'une variable d'environnement (D93).
        if (! $this->app->environment(['local', 'testing'])) {
            URL::forceScheme('https');
            config(['session.secure' => true]);
        }

        Event::subscribe(RecordAuthenticationEvents::class);

        // Espace client (D111) : limitation des pages, des connexions et des formulaires.
        ClientRateLimits::register();

        // Journal d'audit : consultation réservée au super admin, aucune modification.
        Gate::policy(Activity::class, ActivityPolicy::class);
        // Adresse IP et appareil des entrées écrites depuis l'application (BO-Audit, D92).
        Activity::creating(fn (Activity $activity) => app(RecordActivityOrigin::class)($activity));

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
    }
}
