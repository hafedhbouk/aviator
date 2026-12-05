<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport\Journals;

use App\Domain\AccountingExport\ExportMonth;
use App\Domain\AccountingExport\JournalRow;
use App\Enums\AccountingJournal;

/**
 * Journal comptable (référentiel v1.0 §9, D71) : colonnes du référentiel, dans leur ordre,
 * et lignes d'un mois pour une agence ou pour les quatre (null = consolidé, D75). Une classe
 * par journal : colonnes et ordre isolés, pour suivre la réponse du cabinet (Q1, Q82).
 * Lecture seule ; aucune coordonnée de client (D13).
 */
interface Journal
{
    public function journal(): AccountingJournal;

    /**
     * @return list<string>
     */
    public function columns(): array;

    /**
     * @return list<JournalRow>
     */
    public function rows(ExportMonth $month, ?int $agencyId): array;
}
