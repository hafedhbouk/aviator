<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Domain\CustomerPortal\Reviews\ReviewRating;
use App\Models\Review;
use App\Models\User;
use App\Support\Authorization\Role;
use Illuminate\Support\Collection;

/**
 * Avis après location (L-19, D117), côté back-office : lus par le super admin et l'admin
 * seulement ; jamais publiés, jamais mêlés aux recommandations internes (K-08) ni à la fiche
 * vue par les agences.
 */
final class ReviewBoard
{
    /** Avis affichés au plus, le plus récent d'abord. */
    public const LIMIT = 100;

    public static function allowed(?User $user): bool
    {
        return $user !== null && $user->is_active && in_array($user->profile(), [Role::SuperAdmin, Role::Admin], true);
    }

    /**
     * @return Collection<int, Review>
     */
    public function latest(): Collection
    {
        return Review::query()->with(['customer', 'contract', 'agency'])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(self::LIMIT)->get()->toBase();
    }

    public function count(): int
    {
        return Review::query()->count();
    }

    /** Note moyenne au dixième, « 4,2 / 5 » ; « — » sans avis. Calcul entier (aucun flottant). */
    public function average(): string
    {
        $count = $this->count();

        if ($count === 0) {
            return '—';
        }

        $tenths = intdiv(10 * (int) Review::query()->sum('rating') + intdiv($count, 2), $count);

        return intdiv($tenths, 10).','.($tenths % 10).' / '.ReviewRating::MAX;
    }

    /**
     * Nombre d'avis par note, de 5 à 1.
     *
     * @return array<int, int>
     */
    public function distribution(): array
    {
        $result = [];

        for ($rating = ReviewRating::MAX; $rating >= ReviewRating::MIN; $rating--) {
            $result[$rating] = Review::query()->where('rating', $rating)->count();
        }

        return $result;
    }

    /** « ★★★★☆ » */
    public static function stars(int $rating): string
    {
        return str_repeat('★', $rating).str_repeat('☆', ReviewRating::MAX - $rating);
    }
}
