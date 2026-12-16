<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Profile;

use App\Enums\CustomerDocumentSlot;
use App\Support\Ui\Tone;

/**
 * Un emplacement de « Mes documents » (C-Compte, L-04) : dernière pièce envoyée et son état
 * (« ● Vérifiée · valable jusqu'en 06/2030 », « ▲ Expire le … », « ◷ Envoyée · en
 * vérification »…), action proposée. `reason` : motif d'un refus, écrit par l'agence pour le
 * client.
 */
final readonly class DocumentCard
{
    public function __construct(
        public CustomerDocumentSlot $slot,
        public ?string $publicId,
        public ?string $typeLabel,
        public Tone $tone,
        public string $glyph,
        public string $status,
        public string $action,
        public ?string $reason,
    ) {}
}
