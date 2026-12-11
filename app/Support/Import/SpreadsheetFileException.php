<?php

declare(strict_types=1);

namespace App\Support\Import;

use RuntimeException;

/**
 * Fichier tableur refusé (format, en-têtes, taille, lecture), avec un message
 * affichable en français qui ne recopie aucune valeur du fichier. Chaque import le
 * transforme en refus de son propre domaine.
 */
final class SpreadsheetFileException extends RuntimeException {}
