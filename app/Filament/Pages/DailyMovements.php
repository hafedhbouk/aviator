<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Statistics\DashboardIndicators;
use App\Domain\Statistics\StatisticsFilter;
use App\Domain\Statistics\StatisticsTab;
use App\Filament\Pages\Today\TodayBoard;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Contract;
use App\Models\User;
use App\Support\Agency\CurrentAgency;
use App\Support\Money\Money;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Throwable;

/**
 * « Aujourd'hui » (BO-Dashboard-Agence, R-Agence-Tablette ; écrans E4 et E5, parcours P3 et
 * P4, étape 1) : départs et retours du jour à l'heure de Tunis, pour les agences de
 * l'utilisateur (RG-13 : la portée par agence s'applique aux requêtes). Départs :
 * réservations confirmées sans contrat, contrats en brouillon qui partent aujourd'hui et
 * contrats déjà partis ; retours : contrats en cours à rendre aujourd'hui ou en retard, et
 * contrats déjà rentrés. Badges : client en vigilance ou sur liste noire, véhicule à
 * affecter, document du véhicule à échéance pendant la location, retard. Aucune coordonnée
 * du client (D13). Données : TodayBoard (lecture seule).
 */
class DailyMovements extends Page
{
    protected string $view = 'filament.pages.today';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSun;

    protected static ?string $navigationLabel = 'Aujourd’hui';

    protected static ?string $title = 'Aujourd’hui';

    protected static ?string $slug = 'comptoir/jour';

    private ?TodayBoard $board = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', Contract::class) ?? false;
    }

    public function board(): TodayBoard
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $this->board ??= new TodayBoard($user);
    }

    /**
     * Carte « Activité de l'agence » du mois en cours (BO-Dashboard-Agence, zone 5) : CA HT,
     * contrats, utilisation, impayés de l'agence de l'utilisateur (toutes les agences pour le
     * siège). false : carte absente (aucun droit sur les statistiques) ; null : lecture en
     * échec, la carte affiche son erreur et le reste de la page reste utilisable.
     *
     * @return array{revenue: Money, contracts: int, utilisation: ?string, unpaid: Money}|false|null
     */
    public function agencyActivity(): array|false|null
    {
        $user = auth()->user();

        if (! $user instanceof User || StatisticsTab::available($user) === []) {
            return false;
        }

        try {
            $month = CarbonImmutable::now((string) config('app.timezone'));

            return app(DashboardIndicators::class)->agencyActivity(new StatisticsFilter($month, $month, app(CurrentAgency::class)->id($user)));
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    public function statisticsUrl(): ?string
    {
        return StatisticsPage::canAccess() ? StatisticsPage::getUrl(['tab' => StatisticsTab::Activity->value]) : null;
    }

    /** « Réessayer » d'une carte en erreur : la page est simplement relue. */
    public function retry(): void {}

    public function getTitle(): string|Htmlable
    {
        return $this->board()->title();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->board()->subtitle();
    }

    /**
     * « Encaisser » ouvre la caisse du jour (BO-Caisse) ;
     * « Nouveau contrat » passe par une nouvelle réservation, puis le contrat (décision C15).
     *
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('collect')->label('Encaisser')->color('gray')
                ->url(fn (): string => CashRegisterPage::getUrl())
                ->visible(fn (): bool => CashRegisterPage::canAccess()),
            Action::make('newContract')->label('Nouveau contrat')->color('gray')
                ->url(fn (): string => ReservationResource::getUrl('create'))
                ->visible(fn (): bool => ReservationResource::canCreate()),
            Action::make('newReservation')->label('+ Nouvelle réservation')
                ->url(fn (): string => ReservationResource::getUrl('create'))
                ->visible(fn (): bool => ReservationResource::canCreate()),
        ];
    }
}
