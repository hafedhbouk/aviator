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
    /** Engagements sous le bandeau de l'accueil (D135, lot R2), chacun avec sa source interne. */
    case Guarantees = 'guarantees';
    /** Chiffres clés de l'accueil (D135, lot R2), chacun avec sa source interne. */
    case Figures = 'figures';

    public function label(): string
    {
        return match ($this) {
            self::Home => 'Accueil : nos atouts',
            self::Services => 'Nos services',
            self::About => 'À propos',
            self::Faq => 'Questions fréquentes',
            self::Legal => 'Mentions légales',
            self::Guarantees => 'Accueil : nos engagements',
            self::Figures => 'Accueil : chiffres clés',
        };
    }

    /** Route de la page publique ; null pour les atouts, affichés sur l'accueil. */
    public function publicRoute(): ?string
    {
        return match ($this) {
            self::Home, self::Guarantees, self::Figures => null,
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
            self::Guarantees => 'Engagement',
            self::Figures => 'Chiffre',
        };
    }

    public function addBlockLabel(): string
    {
        return match ($this) {
            self::Home => 'Ajouter un atout',
            self::Services => 'Ajouter un service',
            self::Faq => 'Ajouter une question',
            self::About, self::Legal => 'Ajouter une partie',
            self::Guarantees => 'Ajouter un engagement',
            self::Figures => 'Ajouter un chiffre',
        };
    }

    public function maxBlocks(): int
    {
        return match ($this) {
            self::Home => 6,
            self::Faq => 30,
            self::Services => 16,
            self::Guarantees, self::Figures => 4,
            default => 12,
        };
    }

    /**
     * Source interne obligatoire pour chaque bloc (D135) : jamais affichée au visiteur, elle
     * dit d'où vient l'affirmation (registre, contrat, statistique du parc…).
     */
    public function requiresSource(): bool
    {
        return $this === self::Guarantees || $this === self::Figures;
    }

    /**
     * Cartes de services (lot R5) : une icône de la liste fixe (ServiceIcon) et le sujet du
     * lien « Demander un devis » (ContactSubject), tous deux facultatifs.
     */
    public function hasServiceCards(): bool
    {
        return $this === self::Services;
    }

    /** Une image par bloc : services et présentation seulement. */
    public function allowsImages(): bool
    {
        return $this === self::Services || $this === self::About;
    }
}
