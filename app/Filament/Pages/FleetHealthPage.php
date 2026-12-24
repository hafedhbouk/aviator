<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Fleet\Health\HealthReport;
use App\Domain\Fleet\Health\VehicleHealth;
use App\Enums\VehicleHealthLevel;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Agency;
use App\Models\User;
use App\Models\Vehicle;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/**
 * « Santé du parc » (avenant « Évolutions du parc », lot E3) : un véhicule par ligne, du plus
 * urgent au moins urgent, avec son état, sa prochaine échéance et ses alertes ; tuiles par
 * état. Portée d'agence appliquée par le modèle ; filtre par agence pour le siège. Données :
 * VehicleHealth (lecture seule).
 */
class FleetHealthPage extends Page
{
    protected string $view = 'filament.pages.fleet-health';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHeart;

    protected static ?string $navigationLabel = 'Santé du parc';

    protected static ?string $title = 'Santé du parc';

    protected static ?string $slug = 'parc/sante';

    #[Url(as: 'agence')]
    public ?int $agency = null;

    #[Url(as: 'etat')]
    public ?string $level = null;

    /** @var list<HealthReport>|null */
    private ?array $reports = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', Vehicle::class) ?? false;
    }

    /**
     * Fil d'Ariane « Véhicules › Santé du parc » : la page s'ouvre depuis la liste des véhicules.
     *
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [VehicleResource::getUrl() => 'Véhicules', 'Santé du parc'];
    }

    /**
     * @return list<HealthReport>
     */
    public function reports(): array
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        $agency = $user->canActOnAllAgencies() ? $this->agency : null;

        return $this->reports ??= app(VehicleHealth::class)->fleet($user, $agency);
    }

    /**
     * Véhicules de l'état choisi par une tuile (tous sinon).
     *
     * @return list<HealthReport>
     */
    public function rows(): array
    {
        $level = VehicleHealthLevel::tryFrom((string) $this->level);

        return $level === null ? $this->reports() : array_values(array_filter($this->reports(), fn (HealthReport $report): bool => $report->level() === $level));
    }

    /**
     * @return array<string, int> nombre de véhicules par état
     */
    public function counts(): array
    {
        return VehicleHealth::counts($this->reports());
    }

    /**
     * Agences du filtre : siège seulement (un utilisateur d'agence ne voit que les siennes).
     *
     * @return array<int, string>
     */
    public function agencies(): array
    {
        $user = auth()->user();

        return $user instanceof User && $user->canActOnAllAgencies()
            ? Agency::query()->orderBy('name')->pluck('name', 'id')->all()
            : [];
    }

    public function filterLevel(?string $level): void
    {
        $this->level = $this->level === $level ? null : $level;
    }

    public function updatedAgency(): void
    {
        $this->reports = null;
    }
}
