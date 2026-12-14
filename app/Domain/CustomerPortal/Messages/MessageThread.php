<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Messages;

use App\Enums\CustomerMessageStatus;

/**
 * Fil de C-Messages (L-18) : type et location concernée, statut, objet, dernière activité,
 * messages dans l'ordre. Rien d'interne à l'agence (réclamation, responsable, échéance).
 */
final readonly class MessageThread
{
    /**
     * @param  list<MessageEntry>  $entries
     */
    public function __construct(
        public string $publicId,
        public string $type,
        public ?string $rental,
        public CustomerMessageStatus $status,
        public string $subject,
        public string $lastActivity,
        public bool $unread,
        public bool $canReply,
        public array $entries,
    ) {}

    /** « Question · Contrat CTR-2026-00012 ». */
    public function heading(): string
    {
        return $this->rental === null ? $this->type : $this->type.' · '.$this->rental;
    }
}
