<?php

declare(strict_types=1);

namespace App\Support\Text;

use Illuminate\Support\Str;

/**
 * Accorde les libellés d'objets (« offre du moment ») dans les titres et messages génériques.
 *
 * Filament n'accorde pas ses textes : « Créer Offre Du Moment », « Aucun(e) dépenses ».
 * Le genre est celui du premier mot du libellé. Un libellé absent de la liste n'est jamais
 * deviné : la phrase reste neutre, et tests/Feature/Ui/DisplayedTextTest.php échoue.
 */
final class FrenchNoun
{
    private const FEMININE = [
        'affectation', 'agence', 'amende', 'caisse', 'catégorie', 'caution', 'demande', 'dépense', 'échéance',
        'entrée', 'facture', 'grille', 'intervention', 'offre', 'option', 'page', 'recommandation',
        'règle', 'réservation', 'saison',
    ];

    private const MASCULINE = [
        'avis', 'changement', 'client', 'code', 'contrat', 'document', 'encaissement', 'financement',
        'fournisseur', 'lieu', 'mois', 'moyen', 'plan', 'relevé', 'sinistre', 'transfert', 'utilisateur', 'véhicule',
    ];

    /** « Créer une offre du moment ». */
    public static function create(string $label): string
    {
        return match (self::isFeminine($label)) {
            true => "Créer une {$label}",
            false => "Créer un {$label}",
            null => "Créer : {$label}",
        };
    }

    /** « Modifier la grille tarifaire », « Modifier l'offre du moment ». */
    public static function edit(string $label): string
    {
        $feminine = self::isFeminine($label);

        return match (true) {
            $feminine === null => "Modifier : {$label}",
            // Aucun libellé ne commence par un « h » ; un « h » aspiré serait à traiter ici.
            in_array(Str::ascii(mb_substr($label, 0, 1)), ['a', 'e', 'i', 'o', 'u', 'y'], true) => "Modifier l'{$label}",
            $feminine => "Modifier la {$label}",
            default => "Modifier le {$label}",
        };
    }

    /** « Aucune dépense ». */
    public static function none(string $label): string
    {
        return match (self::isFeminine($label)) {
            true => "Aucune {$label}",
            false => "Aucun {$label}",
            null => "Aucun élément : {$label}",
        };
    }

    public static function knows(string $label): bool
    {
        return self::isFeminine($label) !== null;
    }

    private static function isFeminine(string $label): ?bool
    {
        $noun = mb_strtolower(Str::before($label, ' '));

        return match (true) {
            in_array($noun, self::FEMININE, true) => true,
            in_array($noun, self::MASCULINE, true) => false,
            default => null,
        };
    }
}
