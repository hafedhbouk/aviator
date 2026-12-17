<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Pages de présentation du site public (avenant D122), à structure fixe (D127) : le super
 * admin en modifie le titre, l'introduction et les blocs, il ne crée pas de page.
 */
enum SitePageKey: string
{
    case Home = 'home';
    case Services = 'services';
    case About = 'about';
    case Faq = 'faq';
    case Legal = 'legal';

    public function label(): string
    {
        return match ($this) {
            self::Home => 'Accueil : nos atouts',
            self::Services => 'Nos services',
            self::About => 'À propos',
            self::Faq => 'Questions fréquentes',
            self::Legal => 'Mentions légales',
        };
    }

    /** Route de la page publique ; null pour les atouts, affichés sur l'accueil. */
    public function publicRoute(): ?string
    {
        return match ($this) {
            self::Home => null,
            self::Services => 'client.services',
            self::About => 'client.about',
            self::Faq => 'client.faq',
            self::Legal => 'client.legal-notice',
        };
    }

    /** Nom d'un bloc de la page, dans le formulaire. */
    public function blockLabel(): string
    {
        return match ($this) {
            self::Home => 'Atout',
            self::Services => 'Service',
            self::Faq => 'Question',
            self::About, self::Legal => 'Partie',
        };
    }

    public function addBlockLabel(): string
    {
        return match ($this) {
            self::Home => 'Ajouter un atout',
            self::Services => 'Ajouter un service',
            self::Faq => 'Ajouter une question',
            self::About, self::Legal => 'Ajouter une partie',
        };
    }

    public function maxBlocks(): int
    {
        return match ($this) {
            self::Home => 6,
            self::Faq => 30,
            default => 12,
        };
    }

    /** Une image par bloc : services et présentation seulement. */
    public function allowsImages(): bool
    {
        return $this === self::Services || $this === self::About;
    }
}
