<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Billing\Exceptions\InvoiceValidationException;
use App\Enums\ExportPeriodStatus;
use App\Models\ExportPeriod;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Garde de période clôturée (RG-12, H-06, D53, D73) : une période d'export close (mois
 * civil, à l'heure de Tunis) refuse toute écriture datée de son mois. Appelé par la
 * validation, l'émission et l'annulation des factures, les avoirs, les encaissements, les
 * cautions (réception, restitution, retenue) et les dépenses (mois d'imputation, Q101) ;
 * filet de sécurité sur les modèles des encaissements, des cautions et des dépenses.
 */
class ClosedPeriodGuard
{
    /**
     * @throws InvoiceValidationException période clôturée
     */
    public function assertOpen(DateTimeInterface $date, string $operation): void
    {
        if ($this->isClosed($date)) {
            throw InvoiceValidationException::closedPeriod($operation, self::month($date)->format('m/Y'));
        }
    }

    public function isClosed(DateTimeInterface $date): bool
    {
        return ExportPeriod::query()
            ->where('month', self::month($date)->toDateString())
            ->where('status', ExportPeriodStatus::Closed)
            ->exists();
    }

    /**
     * Premier jour du mois de la date, à l'heure de Tunis.
     */
    public static function month(DateTimeInterface $date): CarbonImmutable
    {
        return CarbonImmutable::instance($date)->setTimezone((string) config('app.timezone'))->startOfMonth();
    }
}
