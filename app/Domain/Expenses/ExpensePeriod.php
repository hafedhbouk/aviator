<?php

declare(strict_types=1);

namespace App\Domain\Expenses;

use Carbon\CarbonImmutable;

/**
 * Période de lecture des dépenses (BO-Depenses) : le mois, le trimestre ou l'année d'un mois
 * de référence, sur le mois d'imputation (RG-17 : une dépense appartient à un seul mois).
 */
final readonly class ExpensePeriod
{
    public const KINDS = ['month', 'quarter', 'year'];

    private function __construct(
        public string $kind,
        public CarbonImmutable $reference,
        public CarbonImmutable $from,
        public CarbonImmutable $to,
    ) {}

    /**
     * @param  string  $month  mois de référence « AAAA-MM » ; invalide : mois en cours
     */
    public static function of(string $kind, string $month): self
    {
        $kind = in_array($kind, self::KINDS, true) ? $kind : 'month';
        $reference = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1
            ? CarbonImmutable::createFromFormat('!Y-m', $month)
            : null;
        $reference = $reference instanceof CarbonImmutable ? $reference : CarbonImmutable::today((string) config('app.timezone'))->startOfMonth();

        return match ($kind) {
            'quarter' => new self($kind, $reference, $reference->firstOfQuarter(), $reference->lastOfQuarter()->startOfMonth()),
            'year' => new self($kind, $reference, $reference->startOfYear(), $reference->endOfYear()->startOfMonth()),
            default => new self($kind, $reference, $reference->startOfMonth(), $reference->startOfMonth()),
        };
    }

    /**
     * Libellé : « novembre 2026 », « 4ᵉ trimestre 2026 », « 2026 ».
     */
    public function label(): string
    {
        return match ($this->kind) {
            'quarter' => ($this->from->quarter === 1 ? '1ᵉʳ' : $this->from->quarter.'ᵉ').' trimestre '.$this->from->year,
            'year' => (string) $this->from->year,
            default => $this->from->locale('fr')->translatedFormat('F Y'),
        };
    }
}
