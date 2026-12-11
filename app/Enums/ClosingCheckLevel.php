<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Nature d'un contrôle de la clôture mensuelle (E26, D89) : un contrôle bloquant en défaut
 * interdit la clôture ; un contrôle « à vérifier » en défaut exige la case « Vérifié »
 * (journalisée) ; un contrôle sans objet est affiché sans calcul.
 */
enum ClosingCheckLevel: string
{
    case Blocking = 'blocking';
    case Review = 'review';
    case NotApplicable = 'not_applicable';
}
