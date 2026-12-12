<?php

declare(strict_types=1);

namespace App\Domain\Migration;

/**
 * Ligne d'un fichier de reprise lue et contrôlée par son type (D95) : référence
 * d'origine, libellé affichable (jamais une pièce d'identité, un permis ni une
 * coordonnée), anomalies (sans recopier la valeur fautive) et données prêtes à écrire.
 */
final readonly class ParsedRow
{
    /**
     * @param  list<string>  $anomalies
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public ?string $legacyReference,
        public ?string $label,
        public array $anomalies,
        public array $data,
    ) {}

    public function isValid(): bool
    {
        return $this->anomalies === [];
    }
}
