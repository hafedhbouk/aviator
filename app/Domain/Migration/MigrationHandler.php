<?php

declare(strict_types=1);

namespace App\Domain\Migration;

use App\Enums\MigrationType;
use App\Models\MigrationRun;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Un type de données reprises (D95) : son modèle de colonnes, la lecture d'une ligne et
 * l'écriture de l'objet. Le cadre commun (Migrator) se charge du fichier, de la
 * simulation, de l'idempotence par référence d'origine, des paquets, du rapport, des
 * droits et du journal.
 */
interface MigrationHandler
{
    public function type(): MigrationType;

    /**
     * Colonnes du modèle => en-têtes reconnus (normalisés, SpreadsheetFile::normalize).
     * Doit contenir la colonne `reference_origine`.
     *
     * @return array<string, list<string>>
     */
    public function columns(): array;

    /**
     * Colonnes sans lesquelles le fichier est refusé (`reference_origine` comprise).
     *
     * @return list<string>
     */
    public function requiredColumns(): array;

    /**
     * Ce qui manque en base pour importer ce type (paramétrage, véhicules…), en
     * phrases affichables. Vide : l'import est possible.
     *
     * @return list<string>
     */
    public function missingPrerequisites(): array;

    /**
     * Lit et contrôle une ligne, sans rien écrire.
     *
     * @param  array<string, string|DateTimeInterface|null>  $values
     */
    public function parse(array $values): ParsedRow;

    /**
     * Motif si l'objet existe déjà hors de la reprise (par exemple un véhicule saisi à la
     * main avec la même immatriculation) : la ligne est alors ignorée, jamais écrasée.
     */
    public function alreadyPresent(ParsedRow $row): ?string;

    /**
     * Écrit l'objet d'une ligne valide, dans la transaction du paquet. Une règle métier
     * refusée lève MigrationException::rowRefused() : la ligne est rejetée, sans effet.
     */
    public function import(ParsedRow $row, MigrationRun $run, User $actor): Model;
}
