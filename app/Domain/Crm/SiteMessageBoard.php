<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Domain\Site\VisitorMessages;
use App\Models\SiteMessage;
use Illuminate\Support\Collection;

/**
 * Messages des visiteurs du site public (D128), dans « Suivi clients » : ceux de l'agence de
 * l'utilisateur (AgencyScope), pas encore traités, le plus ancien d'abord.
 */
final readonly class SiteMessageBoard
{
    /** Messages affichés au plus. */
    public const LIMIT = 50;

    public function __construct(private VisitorMessages $messages) {}

    /** Le bloc s'affiche si le formulaire est ouvert, ou s'il reste des messages à traiter. */
    public function isShown(): bool
    {
        return $this->messages->isOpen() || $this->waitingCount() > 0;
    }

    /**
     * @return Collection<int, SiteMessage>
     */
    public function waiting(): Collection
    {
        return SiteMessage::query()->with('agency')->whereNull('handled_at')
            ->orderBy('created_at')->orderBy('id')->limit(self::LIMIT)->get()->toBase();
    }

    public function waitingCount(): int
    {
        return SiteMessage::query()->whereNull('handled_at')->count();
    }
}
