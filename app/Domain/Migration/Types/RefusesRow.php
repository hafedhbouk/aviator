<?php

declare(strict_types=1);

namespace App\Domain\Migration\Types;

use App\Domain\Migration\MigrationException;
use Closure;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Écriture d'une ligne de reprise par les actions du domaine : leurs refus (validation,
 * exception métier d'un module `App\Domain\…`, messages en français sans donnée
 * sensible) deviennent un refus de la ligne, qui est rejetée sans effet (D95). Toute
 * autre erreur (base, programmation) remonte et annule le paquet entier.
 */
trait RefusesRow
{
    /**
     * @template T
     *
     * @param  Closure(): T  $write
     * @return T
     */
    private function refusing(Closure $write): mixed
    {
        try {
            return $write();
        } catch (ValidationException $exception) {
            throw MigrationException::rowRefused(implode(' ; ', $exception->validator->errors()->all()));
        } catch (MigrationException $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            if (str_starts_with($exception::class, 'App\\Domain\\')) {
                throw MigrationException::rowRefused($exception->getMessage());
            }

            throw $exception;
        }
    }
}
