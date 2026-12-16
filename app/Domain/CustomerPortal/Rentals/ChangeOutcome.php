<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Rentals;

/**
 * Suite d'une modification ou d'une annulation en ligne (L-11) : faite dans le délai, ou
 * transmise à l'agence au-delà.
 */
enum ChangeOutcome
{
    case Applied;
    case Requested;
}
