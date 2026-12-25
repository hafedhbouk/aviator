<?php

declare(strict_types=1);

namespace App\Support\Ui;

/**
 * État d'une étape d'une frise (x-av.steps, complément « Évolutions du parc », lot C1). La couleur
 * n'est jamais seule : chaque état a un texte lu par les lecteurs d'écran et, quand l'étape est
 * faite ou sans objet, un glyphe à la place de son numéro (05-accessibilite §1).
 */
enum StepState: string
{
    case Done = 'done';
    case Current = 'current';
    case Todo = 'todo';
    /** Étape sautée par le dossier (sinistre clos sans expertise, conducteur désigné…). */
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Done => 'faite',
            self::Current => 'en cours',
            self::Todo => 'à venir',
            self::Skipped => 'sans objet',
        };
    }

    /** Étape franchie : faite, ou sautée parce que le dossier n'en a pas besoin. */
    public function isPassed(): bool
    {
        return $this === self::Done || $this === self::Skipped;
    }
}
