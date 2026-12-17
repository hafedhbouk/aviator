<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

/**
 * Formule, source et limites de chaque indicateur (module I, D82), affichées au survol ou
 * au toucher de ⓘ. Un seul texte par indicateur, partagé par l'écran et l'export.
 */
final class Indicators
{
    public const TEXTS = [
        'revenue' => 'CA HT = lignes des factures validées, hors timbre, au mois d\'émission, moins les avoirs au mois de leur date. Source : agrégat mensuel par véhicule. Limite : une facture sans contrat compte pour l\'agence, pas pour un véhicule.',
        'charges' => 'Charges = dépenses HT au mois d\'imputation, assurance et vignette réparties sur leur période, loyers de leasing HT, intérêts de crédit, plus l\'apport et le prix d\'achat comptant répartis (estimation de gestion). Chaque charge est comptée une fois.',
        'margin' => 'Marge estimée = CA HT − charges. Estimation de gestion, pas un résultat comptable : l\'apport et le prix d\'achat sont répartis selon une méthode à valider.',
        'to_review' => 'Véhicules à revoir : marge des 12 derniers mois négative, ou réparations des 12 derniers mois au-delà du seuil réglé dans Paramétrage › Statistiques (critère désactivé tant que le seuil est vide).',
        'utilisation' => 'Taux d\'utilisation = jours loués ÷ jours disponibles. Jour loué : jour calendaire entamé d\'un contrat. Jour disponible : jour au parc, hors immobilisation.',
        'revenue_per_available_day' => 'Revenu par jour disponible = CA HT ÷ jours où le véhicule était louable. Source : agrégat mensuel par véhicule.',
        'average_daily_price' => 'Prix moyen par jour = moyenne des prix de la grille appliqués à chaque jour des contrats partis dans la période, avant remise.',
        'average_duration' => 'Durée moyenne = jours du devis ÷ nombre de contrats partis dans la période.',
        'immobilised_days' => 'Jours d\'immobilisation = jours entamés où le véhicule était indisponible (maintenance, sinistre, démarche administrative, autre motif), par motif.',
        'charges_12' => 'Charges de tous les véhicules sur la période, toutes natures, dont l\'apport et le prix d\'achat répartis (estimation).',
        'commitments' => 'Engagements restants = loyers de leasing HT et mensualités de crédit non échus des financements en cours. La levée d\'option n\'est comptée qu\'une fois décidée.',
        'leasing_ends' => 'Contrats de leasing en cours dont la dernière échéance tombe dans les 6 prochains mois.',
        'cost_per_km' => 'Coût au kilomètre = charges ÷ kilomètres parcourus d\'après les relevés de compteur ; « — » sous 1 km.',
        'customers_new' => 'Nouveaux clients : fiches créées dans la période. Clients actifs : au moins un contrat parti dans la période.',
        'returning_rate' => 'Taux de fidélité = clients actifs ayant déjà loué avant la période ÷ clients actifs.',
        'unpaid' => 'Impayés = reste dû des factures validées non soldées, au jour du calcul, par ancienneté depuis l\'échéance.',
        'deposits' => 'Cautions en cours = reçu − restitué − retenu des cautions non soldées, au jour du calcul. Une caution n\'est pas du chiffre d\'affaires.',
        'retentions' => 'Retenues sur caution enregistrées et sinistres survenus dans la période ; part non couverte = coût estimé − indemnisation.',
    ];

    public static function text(string $key): string
    {
        return self::TEXTS[$key] ?? '';
    }
}
