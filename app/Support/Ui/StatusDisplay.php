<?php

declare(strict_types=1);

namespace App\Support\Ui;

/**
 * Statut affiché qui n'est pas un cas d'enum : état dérivé des données (retour en retard,
 * impayée > 30 j, retenue à approuver…) calculé par un présentateur, jamais par la vue.
 */
final readonly class StatusDisplay implements PresentsStatus
{
    public function __construct(
        private string $label,
        private string $glyph,
        private Tone $tone,
    ) {}

    public static function from(PresentsStatus $status): self
    {
        return new self($status->label(), $status->glyph(), $status->tone());
    }

    public function label(): string
    {
        return $this->label;
    }

    public function glyph(): string
    {
        return $this->glyph;
    }

    public function tone(): Tone
    {
        return $this->tone;
    }
}
