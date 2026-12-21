<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Origine d'un avis client du site public (D134), affichée sous l'avis.
 */
enum TestimonialSource: string
{
    case AfterRental = 'after_rental';
    case Agency = 'agency';
    case Google = 'google';
    case Email = 'email';
    case Phone = 'phone';

    public function label(): string
    {
        return match ($this) {
            self::AfterRental => 'avis après location',
            self::Agency => 'avis laissé en agence',
            self::Google => 'avis Google',
            self::Email => 'avis reçu par e-mail',
            self::Phone => 'avis recueilli par téléphone',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = ucfirst($case->label());
        }

        return $options;
    }
}
