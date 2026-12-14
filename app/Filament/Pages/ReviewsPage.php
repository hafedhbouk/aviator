<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Crm\CustomerRecordAccess;
use App\Domain\Crm\ReviewBoard;
use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Review;
use App\Models\User;
use Filament\Pages\Page;

/**
 * « Avis clients » (L-19, D117) : avis donnés après une location clôturée, lus par le super
 * admin et l'admin seulement ; jamais publiés, jamais mêlés aux recommandations internes.
 * Ouverte depuis « Suivi clients » ; hors menu (docs/ui/03-navigation.md §2 inchangé).
 * Lecture seule. Règles : ReviewBoard.
 */
class ReviewsPage extends Page
{
    protected string $view = 'filament.pages.reviews';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Avis clients';

    protected static ?string $slug = 'avis-clients';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ReviewBoard::allowed($user);
    }

    public function getSubheading(): string
    {
        return 'Avis donnés dans l\'espace client après une location clôturée · lus par la direction, jamais publiés, distincts des recommandations internes';
    }

    public function board(): ReviewBoard
    {
        return app(ReviewBoard::class);
    }

    /** Lien vers la fiche, seulement si l'utilisateur peut l'ouvrir (D60). */
    public function customerUrl(Review $review): ?string
    {
        $user = auth()->user();

        return $user instanceof User && app(CustomerRecordAccess::class)->canOpen($user, $review->customer)
            ? CustomerResource::getUrl('view', ['record' => $review->customer])
            : null;
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        return ['Clients', 'Suivi clients', 'Avis clients'];
    }
}
