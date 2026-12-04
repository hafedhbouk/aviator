<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Support\Ui\PresentsStatus;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/**
 * En-tête des fiches de document (BO-Resa-Detail, BO-Contrat-Detail, BO-Facture-Detail,
 * BO-Leasing) : titre métier (« Facture AVI-000001 ») et sous-titre avec la pastille de statut
 * puis le contexte (client, véhicule, agence…), au lieu de « Afficher … ».
 */
trait DocumentHeading
{
    /**
     * @param  list<string|null>  $context
     */
    protected static function headingLine(?PresentsStatus $status, array $context): HtmlString
    {
        $badge = $status === null ? '' : Blade::render('<x-av.badge :status="$status" />', ['status' => $status]);
        $text = e(implode(' · ', array_filter($context, fn (?string $part): bool => filled($part))));

        return new HtmlString('<span class="inline-flex flex-wrap items-center gap-2">'.$badge.'<span>'.$text.'</span></span>');
    }
}
