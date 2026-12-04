<?php

declare(strict_types=1);

namespace App\Filament\Resources\CustomerRecommendations\Pages;

use App\Domain\Crm\RecommendationBoard;
use App\Enums\RecommendationLevel;
use App\Filament\Pages\CustomerSearchPage;
use App\Filament\Resources\CustomerRecommendations\CustomerRecommendationResource;
use App\Filament\Widgets\RecommendationDecisions;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Recommandations et liste noire (BO-Recos) : répartition par niveau, demandes en
 * attente (super admin, RecommendationDecisions), dernières recommandations des 4 agences.
 */
class ListCustomerRecommendations extends ListRecords
{
    protected static string $resource = CustomerRecommendationResource::class;

    protected string $view = 'filament.resources.customer-recommendations.list-customer-recommendations';

    public function getTitle(): string|Htmlable
    {
        return 'Recommandations et liste noire';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Partagées entre les 4 agences · motifs uniquement factuels · jamais visibles par le client';
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [CustomerSearchPage::getUrl() => 'Clients', 'Recommandations'];
    }

    /**
     * Segments de la barre (x-av.progress) et légende : couleur du niveau, comme sa pastille.
     *
     * @return list<array{level: RecommendationLevel, count: int, value: string, class: string}>
     */
    public function distribution(): array
    {
        $counts = app(RecommendationBoard::class)->distribution();
        $total = max(1, array_sum($counts));

        return array_map(fn (RecommendationLevel $level): array => [
            'level' => $level,
            'count' => $counts[$level->value],
            'value' => (string) BigDecimal::of($counts[$level->value] * 100)->dividedBy($total, 2, RoundingMode::HalfUp),
            'class' => match ($level) {
                RecommendationLevel::Recommended => 'bg-success',
                RecommendationLevel::Standard => 'bg-line-strong',
                RecommendationLevel::Watch => 'bg-warning',
                RecommendationLevel::Blacklist => 'bg-ink',
            },
        ], RecommendationLevel::cases());
    }

    public function showsDecisions(): bool
    {
        return RecommendationDecisions::canView();
    }
}
