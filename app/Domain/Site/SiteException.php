<?php

declare(strict_types=1);

namespace App\Domain\Site;

use App\Enums\SitePageKey;
use RuntimeException;

/**
 * Refus d'une modification du site public. Le message s'affiche tel quel.
 */
final class SiteException extends RuntimeException
{
    public static function notAllowed(): self
    {
        return new self('Seul le super admin peut modifier le site public.');
    }

    public static function emptyPage(SitePageKey $key): self
    {
        return new self("Page « {$key->label()} » non publiée : ajoutez au moins un bloc.");
    }

    public static function placeholderLeft(string $what): self
    {
        return new self("{$what} : remplacez d'abord tous les textes marqués « ".SiteContent::PLACEHOLDER.' ».');
    }

    public static function contactClosed(): self
    {
        return new self('Le formulaire de contact est fermé.');
    }

    public static function offerEnded(): self
    {
        return new self('Offre non publiée : sa date de fin est passée.');
    }

    public static function testimonialWithoutConsent(): self
    {
        return new self('Avis non publié : saisissez d\'abord la date de l\'accord du client.');
    }
}
