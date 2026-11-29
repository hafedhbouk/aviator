<?php

declare(strict_types=1);

namespace App\Support\Ui;

/**
 * Tons des statuts et des messages (docs/ui/01-fondations.md §1.3, tokens « status_tones »).
 * Les classes Tailwind sont écrites en entier pour être trouvées à la compilation.
 * Le ton « approval » (violet) sert uniquement aux demandes soumises au super admin.
 */
enum Tone: string
{
    case Success = 'success';
    case Info = 'info';
    case Brand = 'brand';
    case Warning = 'warning';
    case Danger = 'danger';
    case Approval = 'approval';
    case Neutral = 'neutral';
    case Dark = 'dark';

    /**
     * Pastille de statut : fond doux et texte -700 (contraste ≥ 4,5:1), ou fond plein.
     */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Success => 'bg-success-50 text-success-700',
            self::Info => 'bg-info-50 text-info-700',
            self::Brand => 'bg-marine text-white',
            self::Warning => 'bg-warning-50 text-warning-700',
            self::Danger => 'bg-danger-50 text-danger-700',
            self::Approval => 'bg-approval-50 text-approval-700',
            self::Neutral => 'bg-neutral-50 text-neutral-700',
            self::Dark => 'bg-ink text-white',
        };
    }

    /**
     * Encart d'alerte (x-av.alert) : fond -50, bordure -200, texte -700.
     */
    public function alertClasses(): string
    {
        return match ($this) {
            self::Success => 'border-success-200 bg-success-50 text-success-700',
            self::Info, self::Brand => 'border-info-200 bg-info-50 text-info-700',
            self::Warning => 'border-warning-200 bg-warning-50 text-warning-700',
            self::Danger => 'border-danger-200 bg-danger-50 text-danger-700',
            self::Approval => 'border-approval-200 bg-approval-50 text-approval-700',
            self::Neutral => 'border-line bg-neutral-50 text-neutral-700',
            self::Dark => 'border-ink bg-ink text-white',
        };
    }

    /**
     * Texte seul dans le ton (variation d'un indicateur, écart, délai).
     */
    public function textClass(): string
    {
        return match ($this) {
            self::Success => 'text-success-700',
            self::Info, self::Brand => 'text-info-700',
            self::Warning => 'text-warning-700',
            self::Danger => 'text-danger-700',
            self::Approval => 'text-approval-700',
            self::Neutral => 'text-neutral-700',
            self::Dark => 'text-ink',
        };
    }

    /**
     * Cercle d'un état d'écran (x-av.state) et icône dans le ton.
     */
    public function softCircleClasses(): string
    {
        return match ($this) {
            self::Success => 'bg-success-50 text-success-700',
            self::Info, self::Brand => 'bg-info-50 text-info-700',
            self::Warning => 'bg-warning-50 text-warning-700',
            self::Danger => 'bg-danger-50 text-danger-700',
            self::Approval => 'bg-approval-50 text-approval-700',
            self::Neutral => 'bg-neutral-50 text-neutral-700',
            self::Dark => 'bg-marine-50 text-marine',
        };
    }
}
