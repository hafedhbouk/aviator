<?php

declare(strict_types=1);

namespace App\Support\Ui;

use Carbon\CarbonImmutable;

/**
 * Une étape d'une frise (lot C1) : libellé, état, date quand elle est connue, précision
 * (« Contestée », « Hors location »…). Préparée par le domaine ; la vue ne fait que l'afficher.
 */
final readonly class ProgressStep
{
    public function __construct(
        public string $label,
        public StepState $state,
        public ?CarbonImmutable $at = null,
        public ?string $note = null,
    ) {}

    public static function done(string $label, ?CarbonImmutable $at = null, ?string $note = null): self
    {
        return new self($label, StepState::Done, $at, $note);
    }

    public static function todo(string $label, ?string $note = null): self
    {
        return new self($label, StepState::Todo, null, $note);
    }

    public static function current(string $label, ?CarbonImmutable $at = null, ?string $note = null): self
    {
        return new self($label, StepState::Current, $at, $note);
    }

    public static function skipped(string $label, ?string $note = null): self
    {
        return new self($label, StepState::Skipped, null, $note);
    }

    public function withState(StepState $state): self
    {
        return new self($this->label, $state, $this->at, $this->note);
    }
}
