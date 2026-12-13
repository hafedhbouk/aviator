<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Booking;

use App\Domain\Availability\Exceptions\InvalidPeriod;
use App\Domain\Availability\Exceptions\ReservationException;
use App\Domain\Availability\Period;
use App\Domain\Availability\ReservationHold;
use App\Domain\Availability\ReservationRules;
use App\Domain\CustomerPortal\Booking\Exceptions\CategoryUnavailable;
use App\Domain\CustomerPortal\Catalogue\CatalogueAgency;
use App\Domain\CustomerPortal\Catalogue\PublicCatalogue;
use App\Domain\Pricing\BillableDurationCalculator;
use App\Domain\Pricing\Exceptions\QuoteUnavailable;
use App\Domain\Pricing\PriceQuote;
use App\Domain\Pricing\QuoteCalculator;
use App\Domain\Setup\CategoryRules;
use App\Models\Option;
use App\Models\VehicleCategory;
use App\Settings\OnlineSettings;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Recherche et devis de l'espace client (L-07, L-08), par les services du comptoir (RG-18) :
 *
 * - période contrôlée par ReservationRules (départ passé, durée minimale, préavis) ;
 * - catégorie proposée si elle est présentable dans l'agence (PublicCatalogue), si sa
 *   capacité restante est d'au moins un véhicule (ReservationHold::freeUnits, même
 *   décompte qu'au comptoir) et si QuoteCalculator sait la tarifer pour la période ;
 * - devis par QuoteCalculator, sans remise ; options désignées par leur code.
 *
 * Aucune règle dans la vue ni dans le contrôleur : ils affichent ce qui sort d'ici.
 * Lecture seule : rien n'est réservé ni retenu avant le lot L8 (SaveReservation, sous verrou).
 */
final class OnlineBooking
{
    public function __construct(
        private readonly PublicCatalogue $catalogue,
        private readonly ReservationRules $rules,
        private readonly ReservationHold $hold,
        private readonly QuoteCalculator $quotes,
        private readonly BillableDurationCalculator $duration,
        private readonly OnlineSettings $settings,
    ) {}

    /**
     * @param  array<string, mixed>  $input  agence, depart, retour (format SearchCriteria::DATE_FORMAT)
     *
     * @throws ValidationException champ et message, sous « agence », « depart » ou « retour »
     */
    public function criteria(array $input): SearchCriteria
    {
        $code = is_string($input['agence'] ?? null) ? $input['agence'] : null;
        $agency = $code === null ? null : $this->catalogue->agency($code);

        if ($agency === null || strcasecmp($agency->code, (string) $code) !== 0) {
            throw ValidationException::withMessages(['agence' => 'Choisissez une agence de départ.']);
        }

        $startsAt = self::date($input['depart'] ?? null);
        $endsAt = self::date($input['retour'] ?? null);

        $errors = [];
        if ($startsAt === null) {
            $errors['depart'] = 'Indiquez la date et l\'heure de départ.';
        }
        if ($endsAt === null) {
            $errors['retour'] = 'Indiquez la date et l\'heure de retour.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        /** @var CarbonImmutable $startsAt */
        /** @var CarbonImmutable $endsAt */
        try {
            $period = new Period($startsAt, $endsAt);
        } catch (InvalidPeriod) {
            throw ValidationException::withMessages(['retour' => 'Le retour doit être après le départ.']);
        }

        try {
            $this->rules->assert($period, isNew: true);
        } catch (ReservationException $exception) {
            // Durée minimale : erreur sous le retour ; départ passé ou préavis : sous le départ.
            $field = str_starts_with($exception->getMessage(), 'Durée minimale') ? 'retour' : 'depart';

            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }

        return new SearchCriteria($agency, $period, count($this->duration->days($period)));
    }

    /**
     * Catégories disponibles, du moins cher au plus cher (total HT de la période).
     *
     * @return list<AvailableCategory>
     */
    public function available(SearchCriteria $criteria): array
    {
        $agencyId = $this->catalogue->agencyId($criteria->agency);

        if ($agencyId === null) {
            return [];
        }

        $result = [];

        foreach ($this->catalogue->presentableCategories($agencyId) as $category) {
            $quote = $this->quoteIfFree($category, $agencyId, $criteria->period, []);

            if ($quote === null) {
                continue;
            }

            $result[] = new AvailableCategory(
                category: $this->catalogue->present($category, self::lowestDaily($quote)),
                totalExcludingTax: $quote->totalExcludingTax,
                dailyAmount: self::uniformDaily($quote),
                billableDays: $quote->billableDays(),
                deposit: CategoryRules::for($category)->depositAmount,
            );
        }

        usort($result, fn (AvailableCategory $a, AvailableCategory $b): int => $a->totalExcludingTax->compareTo($b->totalExcludingTax));

        return $result;
    }

    /**
     * Autres agences actives qui ont au moins une catégorie disponible aux mêmes dates
     * (suggestion de l'état « aucun véhicule »).
     *
     * @return list<CatalogueAgency>
     */
    public function otherAgencies(SearchCriteria $criteria): array
    {
        $agencies = [];

        foreach ($this->catalogue->agencies() as $agency) {
            if ($agency->code === $criteria->agency->code) {
                continue;
            }

            if ($this->available(new SearchCriteria($agency, $criteria->period, $criteria->billableDays)) !== []) {
                $agencies[] = $agency;
            }
        }

        return $agencies;
    }

    /**
     * Devis d'une catégorie pour la recherche, avec les options choisies par leur code
     * (codes inconnus ou non proposés ignorés).
     *
     * @param  list<string>  $optionCodes
     *
     * @throws CategoryUnavailable catégorie inconnue, non présentable, complète ou sans prix
     */
    public function quote(SearchCriteria $criteria, string $categoryCode, array $optionCodes): OnlineQuote
    {
        $agencyId = $this->catalogue->agencyId($criteria->agency);
        $category = $agencyId === null ? null : $this->catalogue->presentableCategories($agencyId)
            ->first(fn (VehicleCategory $candidate): bool => strcasecmp($candidate->code, $categoryCode) === 0);

        if ($agencyId === null || $category === null) {
            throw CategoryUnavailable::forSearch();
        }

        $offered = $this->offeredOptions();
        $wanted = array_map(mb_strtoupper(...), $optionCodes);
        $selected = $offered->filter(fn (Option $option): bool => in_array(mb_strtoupper($option->code), $wanted, true));

        $quote = $this->quoteIfFree($category, $agencyId, $criteria->period, $selected->mapWithKeys(fn (Option $option): array => [$option->id => 1])->all());

        if ($quote === null) {
            throw CategoryUnavailable::forSearch();
        }

        $lines = [['label' => $category->name.' · '.self::daysLabel($quote->billableDays()), 'amount' => $quote->rentalAmount]];
        foreach ($quote->options as $line) {
            $lines[] = ['label' => $line['label'], 'amount' => $line['amount']];
        }

        return new OnlineQuote(
            criteria: $criteria,
            category: $this->catalogue->present($category, self::lowestDaily($quote)),
            options: $offered->map(fn (Option $option): array => [
                'code' => $option->code,
                'label' => $option->name,
                'per_day' => $option->pricing_unit === 'per_day',
                'unit_amount' => $option->amount ?? Money::zero(),
                'selected' => $selected->contains('id', $option->id),
            ])->values()->all(),
            lines: $lines,
            dailyAmount: self::uniformDaily($quote),
            totalExcludingTax: $quote->totalExcludingTax,
            taxes: $quote->taxes,
            taxNotice: $quote->taxNotice,
            deposit: CategoryRules::for($category)->depositAmount,
            changeDeadlineHours: $this->settings->change_deadline_hours,
            priceQuote: $quote,
        );
    }

    public static function daysLabel(int $days): string
    {
        return $days.' '.($days > 1 ? 'jours' : 'jour');
    }

    /**
     * @param  array<int, int>  $options
     */
    private function quoteIfFree(VehicleCategory $category, int $agencyId, Period $period, array $options): ?PriceQuote
    {
        if ($this->hold->freeUnits($category, $agencyId, $period) < 1) {
            return null;
        }

        try {
            return $this->quotes->quote($category->id, $agencyId, $period, $options);
        } catch (QuoteUnavailable) {
            return null;
        }
    }

    /**
     * Options proposées en ligne : celles que QuoteCalculator sait tarifer (actives, avec
     * un prix et un code fiscal), par nom.
     *
     * @return Collection<int, Option>
     */
    private function offeredOptions(): Collection
    {
        return Option::query()
            ->where('is_active', true)
            ->whereNotNull('amount')
            ->whereNotNull('tax_code_id')
            ->orderBy('name')
            ->get();
    }

    private static function uniformDaily(PriceQuote $quote): ?Money
    {
        $first = $quote->days[0]['daily_amount'] ?? null;

        foreach ($quote->days as $day) {
            if ($first === null || ! $day['daily_amount']->equals($first)) {
                return null;
            }
        }

        return $first;
    }

    private static function lowestDaily(PriceQuote $quote): Money
    {
        $lowest = null;

        foreach ($quote->days as $day) {
            if ($lowest === null || $day['daily_amount']->isLessThan($lowest)) {
                $lowest = $day['daily_amount'];
            }
        }

        return $lowest ?? Money::zero();
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!'.SearchCriteria::DATE_FORMAT, $value);

        return $date instanceof CarbonImmutable && $date->format(SearchCriteria::DATE_FORMAT) === $value ? $date : null;
    }
}
