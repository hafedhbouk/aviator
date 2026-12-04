<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Enums\ContractStatus;
use App\Enums\RecommendationLevel;
use App\Enums\RecommendationStatus;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerRecommendation;
use App\Models\Driver;
use Carbon\CarbonImmutable;

/**
 * Carte d'un client trouvé (BO-CRM-Recherche, K-04, K-10, RG-14) : **seules les
 * informations nécessaires au contrat**. Ni téléphone, ni e-mail, ni adresse, ni numéro
 * de pièce : du permis, seulement les 4 derniers caractères et la date de validité.
 *
 * Le niveau de recommandation et l'alerte valent dans toutes les agences (K-10) ; le
 * nombre de locations compte les contrats de toutes les agences (un nombre, aucun détail).
 *
 * @phpstan-type Card array{customer_id: int, name: string, blacklisted: bool, watched: bool, rentals: int, initials: string, type: string, origin_agency: string|null, level: RecommendationLevel|null, license_tail: string|null, license_expires_on: CarbonImmutable|null, alert_agency: string|null, alert_on: CarbonImmutable|null, needs_completion: bool}
 */
final class CustomerCard
{
    public function __construct(private readonly CustomerRiskGate $risk) {}

    /**
     * @return Card
     */
    public function for(Customer $customer): array
    {
        $level = $this->risk->levelOf($customer);
        $driver = Driver::query()->where('customer_id', $customer->id)->latest('id')->first();
        $alert = in_array($level, [RecommendationLevel::Watch, RecommendationLevel::Blacklist], true)
            ? CustomerRecommendation::query()->with('agency')
                ->where('customer_id', $customer->id)
                ->where('status', RecommendationStatus::Effective->value)
                ->latest('created_at')->latest('id')
                ->first()
            : null;

        return [
            'customer_id' => $customer->id,
            'name' => $customer->displayName(),
            'blacklisted' => $level === RecommendationLevel::Blacklist,
            'watched' => $level === RecommendationLevel::Watch,
            'rentals' => Contract::query()->withoutGlobalScopes()
                ->where('customer_id', $customer->id)
                ->whereNot('status', ContractStatus::Cancelled->value)
                ->count(),
            'initials' => self::initials($customer->displayName()),
            'type' => $customer->type->label(),
            'origin_agency' => $customer->originAgency?->name,
            'level' => $level,
            'license_tail' => $driver !== null ? self::tail($driver->license_number) : null,
            'license_expires_on' => $driver?->license_expires_on,
            'alert_agency' => $alert?->agency?->name,
            'alert_on' => $alert?->created_at,
            'needs_completion' => (bool) $customer->needs_completion,
        ];
    }

    private static function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $first = $words[0] ?? '';
        $last = count($words) > 1 ? $words[count($words) - 1] : '';

        return mb_strtoupper(mb_substr($first, 0, 1).mb_substr($last, 0, 1));
    }

    private static function tail(string $number): string
    {
        $compact = preg_replace('/[^A-Za-z0-9]/', '', $number) ?? '';

        return '…'.mb_substr($compact, -4);
    }
}
