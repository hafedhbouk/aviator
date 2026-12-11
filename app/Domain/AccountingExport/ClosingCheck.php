<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport;

use App\Enums\ClosingCheckLevel;
use App\Enums\ClosingCheckState;

/**
 * Résultat d'un contrôle de la clôture mensuelle (D73, E26, D89). `label` décrit le
 * contrôle réussi, `problem` le défaut ; `items` cite les pièces en cause et `ids` leurs
 * identifiants (au plus quelques-unes), pour l'action directe de BO-Exports. `topic` est
 * l'un des 12 points du référentiel fiscal (§11, ClosingChecks::TOPICS). Un contrôle
 * bloquant en défaut interdit la clôture ; un contrôle « à vérifier » en défaut exige la
 * case « Vérifié ».
 */
final readonly class ClosingCheck
{
    /**
     * @param  list<string>  $items
     * @param  list<int>  $ids
     */
    public function __construct(
        public string $key,
        public string $label,
        public int $count,
        public array $items = [],
        public string $problem = '',
        public array $ids = [],
        public ClosingCheckLevel $level = ClosingCheckLevel::Blocking,
        public string $topic = '',
    ) {}

    public function passed(): bool
    {
        return $this->count === 0;
    }

    public function blocks(): bool
    {
        return $this->level === ClosingCheckLevel::Blocking && ! $this->passed();
    }

    /** Contrôle « à vérifier » en défaut : la case « Vérifié » est exigée avant la clôture. */
    public function needsReview(): bool
    {
        return $this->level === ClosingCheckLevel::Review && ! $this->passed();
    }

    public function state(bool $acknowledged = false): ClosingCheckState
    {
        return match (true) {
            $this->level === ClosingCheckLevel::NotApplicable => ClosingCheckState::NotApplicable,
            $this->passed() => ClosingCheckState::Ok,
            $this->level === ClosingCheckLevel::Blocking => ClosingCheckState::Blocking,
            $acknowledged => ClosingCheckState::Verified,
            default => ClosingCheckState::Review,
        };
    }

    /**
     * Phrase affichée : le contrôle réussi, ou le défaut et les pièces en cause.
     */
    public function text(): string
    {
        if ($this->passed()) {
            return $this->label;
        }

        $more = $this->count > count($this->items) ? ' …' : '';

        return $this->problem.($this->items !== [] ? ' : '.implode(', ', $this->items).$more : '');
    }
}
