<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Fleet\Renewal\FleetRenewal;
use App\Domain\Fleet\Renewal\RenewalReport;
use App\Domain\Statistics\VehicleProfitabilitySheet;
use App\Enums\RenewalRecommendation;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Agency;
use App\Models\User;
use App\Settings\StatisticsSettings;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/**
 * « Renouvellement du parc » (avenant « Évolutions du parc », lot E8) : un véhicule par ligne,
 * les plus urgents en tête, avec son âge, son kilométrage, sa marge sur 12 mois et la
 * recommandation (affichée seulement, D145). Réservé aux profils qui voient la rentabilité
 * (super admin, admin). Hors menu normatif : bouton de la liste des véhicules. Données :
 * FleetRenewal (lecture seule).
 */
class FleetRenewalPage extends Page
{
    protected string $view = 'filament.pages.fleet-renewal';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static ?string $navigationLabel = 'Renouvellement du parc';

    protected static ?string $title = 'Renouvellement du parc';

    protected static ?string $slug = 'parc/renouvellement';

    protected static bool $shouldRegisterNavigation = false;

    #[Url(as: 'agence')]
    public ?int $agency = null;

    #[Url(as: 'reco')]
    public ?string $recommendation = null;

    /** @var list<RenewalReport>|null */
    private ?array $reports = null;

    public static function canAccess(): bool
    {
        return VehicleProfitabilitySheet::visibleTo(auth()->user());
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [VehicleResource::getUrl() => 'Véhicules', 'Renouvellement du parc'];
    }

    /**
     * @return list<RenewalReport>
     */
    public function reports(): array
    {
        $user = auth()->user();
        abort_unless($user instanceof User && self::canAccess(), 403);

        return $this->reports ??= app(FleetRenewal::class)->fleet($user->canActOnAllAgencies() ? $this->agency : null);
    }

    /**
     * Véhicules de la recommandation choisie par une tuile (tous sinon).
     *
     * @return list<RenewalReport>
     */
    public function rows(): array
    {
        $choice = RenewalRecommendation::tryFrom((string) $this->recommendation);

        return $choice === null ? $this->reports() : array_values(array_filter($this->reports(), fn (RenewalReport $report): bool => $report->recommendation === $choice));
    }

    /**
     * @return array<string, int> nombre de véhicules par recommandation
     */
    public function counts(): array
    {
        $counts = array_fill_keys(array_map(fn (RenewalRecommendation $case): string => $case->value, RenewalRecommendation::cases()), 0);
        foreach ($this->reports() as $report) {
            $counts[$report->recommendation->value]++;
        }

        return $counts;
    }

    public function settings(): StatisticsSettings
    {
        return app(StatisticsSettings::class);
    }

    /**
     * @return array<int, string>
     */
    public function agencies(): array
    {
        $user = auth()->user();

        return $user instanceof User && $user->canActOnAllAgencies()
            ? Agency::query()->orderBy('name')->pluck('name', 'id')->all()
            : [];
    }

    public function filterRecommendation(?string $recommendation): void
    {
        $this->recommendation = $this->recommendation === $recommendation ? null : $recommendation;
    }

    public function updatedAgency(): void
    {
        $this->reports = null;
    }
}
