<?php

declare(strict_types=1);

namespace App\Domain\Crm\Import;

use App\Enums\CustomerType;
use App\Models\Agency;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;

/**
 * Contrôle et conversion d'une ligne du fichier d'import (D63, modèle de colonnes).
 * Une anomalie nomme la colonne en cause, **jamais la valeur** (le rapport est
 * téléchargé et conservé : il ne recopie aucune donnée fautive).
 *
 * @phpstan-type Parsed array{
 *     customer: array<string, mixed>,
 *     license: array{license_number: string, license_issued_on: CarbonImmutable|null}|null,
 *     name: string|null,
 *     anomalies: list<string>,
 *     incomplete: bool,
 * }
 */
final class CustomerImportRowParser
{
    /** Types de pièce du fichier => types de la fiche client. */
    public const DOCUMENT_TYPES = ['cin' => 'cin', 'passeport' => 'passport', 'carte_sejour' => 'residence_permit'];

    public const CUSTOMER_TYPES = ['particulier' => CustomerType::Individual, 'entreprise' => CustomerType::Company];

    private const PHONE_PATTERN = '/^[+0-9 ().\-]{8,32}$/';

    /** @var array<string, int>|null code d'agence => identifiant */
    private ?array $agencies = null;

    /**
     * @param  array<string, string|DateTimeInterface|null>  $values  valeurs par colonne du modèle
     * @return Parsed
     */
    public function parse(array $values): array
    {
        $anomalies = [];
        $text = function (string $column, int $max) use ($values, &$anomalies): ?string {
            $value = $values[$column] ?? null;

            if ($value instanceof DateTimeInterface) {
                $anomalies[] = "« {$column} » : date au lieu d'un texte";

                return null;
            }

            if ($value !== null && mb_strlen($value) > $max) {
                $anomalies[] = "« {$column} » : plus de {$max} caractères";

                return null;
            }

            return $value;
        };

        $typeValue = $text('type', 32);
        $type = $typeValue === null ? null : (self::CUSTOMER_TYPES[mb_strtolower(Str::ascii($typeValue))] ?? null);

        if ($typeValue === null) {
            $anomalies[] = '« type » : obligatoire (particulier ou entreprise)';
        } elseif ($type === null) {
            $anomalies[] = '« type » : valeur hors liste (particulier ou entreprise)';
        }

        $individual = $type !== CustomerType::Company;
        $firstName = $text('prenom', 100);
        $lastName = $text('nom', 100);
        $companyName = $text('raison_sociale', 255);
        $name = null;

        if ($type === CustomerType::Company) {
            if ($companyName === null && ($values['raison_sociale'] ?? null) === null) {
                $anomalies[] = '« raison_sociale » : obligatoire pour une entreprise';
            }
            $name = $companyName;
        } elseif ($type === CustomerType::Individual) {
            foreach (['prenom' => $firstName, 'nom' => $lastName] as $column => $value) {
                if ($value === null && ($values[$column] ?? null) === null) {
                    $anomalies[] = "« {$column} » : obligatoire pour un particulier";
                }
            }
            $name = $firstName !== null && $lastName !== null ? $firstName.' '.$lastName : ($lastName ?? $firstName);
        } else {
            $name = $companyName ?? (($firstName !== null || $lastName !== null) ? trim($firstName.' '.$lastName) : null);
        }

        $phone = $text('telephone', 32);
        if ($phone !== null && preg_match(self::PHONE_PATTERN, $phone) !== 1) {
            $anomalies[] = '« telephone » : format non reconnu';
            $phone = null;
        }

        $email = $text('email', 255);
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $anomalies[] = '« email » : adresse non valide';
            $email = null;
        }

        $nationality = $this->countryCode($text('nationalite', 2), 'nationalite', $anomalies);
        $country = $this->countryCode($text('pays', 2), 'pays', $anomalies);

        $documentNumber = $text('numero_piece', 64);
        $documentTypeValue = $text('type_piece', 32);
        $documentType = $documentTypeValue === null ? null : (self::DOCUMENT_TYPES[str_replace([' ', '-'], '_', mb_strtolower(Str::ascii($documentTypeValue)))] ?? null);

        if ($documentTypeValue !== null && $documentType === null) {
            $anomalies[] = '« type_piece » : valeur hors liste (cin, passeport ou carte_sejour)';
        } elseif ($documentNumber !== null && $documentType === null) {
            $anomalies[] = '« type_piece » : obligatoire avec un numéro de pièce';
        }

        // Une CIN de 7 chiffres vient presque toujours d'une colonne Excel au format
        // nombre, qui a perdu le zéro initial : rien n'est deviné.
        if ($documentType === 'cin' && $documentNumber !== null && preg_match('/^\d{1,7}$/', $documentNumber) === 1) {
            $anomalies[] = '« numero_piece » : CIN de moins de 8 chiffres (zéro initial perdu ? mettez la colonne au format texte)';
            $documentNumber = null;
        }

        $license = $text('numero_permis', 64);
        if ($license !== null && $type === CustomerType::Company) {
            $anomalies[] = '« numero_permis » : une entreprise n\'a pas de permis ; ses conducteurs se saisissent sur la fiche';
            $license = null;
        }

        $agencyCode = $text('agence_origine', 16);
        $agencyId = $agencyCode === null ? null : ($this->agencies()[mb_strtoupper($agencyCode)] ?? null);

        if ($agencyCode === null) {
            $anomalies[] = '« agence_origine » : obligatoire ('.implode(', ', array_keys($this->agencies())).')';
        } elseif ($agencyId === null) {
            $anomalies[] = '« agence_origine » : agence inconnue ('.implode(', ', array_keys($this->agencies())).')';
        }

        $customer = [
            'type' => $type?->value,
            'first_name' => $individual ? $firstName : null,
            'last_name' => $individual ? $lastName : null,
            'company_name' => $individual ? null : $companyName,
            'tax_id' => $text('matricule_fiscal', 32),
            'trade_register' => $text('rne', 64),
            'birth_date' => $this->date($values, 'date_naissance', $anomalies, past: true),
            'nationality' => $nationality,
            'phone' => $phone,
            'email' => $email,
            'address' => $text('adresse', 255),
            'city' => $text('ville', 100),
            'country' => $country,
            'id_document_type' => $documentNumber !== null ? $documentType : null,
            'id_document_number' => $documentNumber,
            'id_document_expires_at' => $this->date($values, 'expiration_piece', $anomalies, past: false),
            'origin_agency_id' => $agencyId,
            'acquisition_source' => $text('source', 32),
        ];

        $issuedOn = $this->date($values, 'date_permis', $anomalies, past: true);

        return [
            'customer' => $customer,
            'license' => $license !== null ? ['license_number' => $license, 'license_issued_on' => $issuedOn] : null,
            'name' => $name !== null ? Str::limit($name, 80) : null,
            'anomalies' => $anomalies,
            'incomplete' => $documentNumber === null && $license === null,
        ];
    }

    /**
     * Nom affiché au rapport, sans contrôle : seulement s'il est lisible.
     *
     * @param  array<string, string|DateTimeInterface|null>  $values
     */
    public function nameOf(array $values): ?string
    {
        return $this->parse($values)['name'];
    }

    /**
     * @param  list<string>  $anomalies
     */
    private function countryCode(?string $value, string $column, array &$anomalies): ?string
    {
        if ($value === null) {
            return null;
        }

        if (preg_match('/^[A-Za-z]{2}$/', $value) !== 1) {
            $anomalies[] = "« {$column} » : code pays à deux lettres attendu (TN, FR…)";

            return null;
        }

        return mb_strtoupper($value);
    }

    /**
     * Date `JJ/MM/AAAA` (ou `AAAA-MM-JJ`, ou cellule Excel de type date).
     *
     * @param  array<string, string|DateTimeInterface|null>  $values
     * @param  list<string>  $anomalies
     */
    private function date(array $values, string $column, array &$anomalies, bool $past): ?CarbonImmutable
    {
        $value = $values[$column] ?? null;

        if ($value === null) {
            return null;
        }

        $date = $value instanceof DateTimeInterface
            ? CarbonImmutable::instance($value)->startOfDay()
            : $this->parseDate($value);

        if ($date === null || $date->year < 1900 || $date->year > 2100) {
            $anomalies[] = "« {$column} » : date non valide (JJ/MM/AAAA)";

            return null;
        }

        if ($past && ! $date->isPast()) {
            $anomalies[] = "« {$column} » : date dans le futur";

            return null;
        }

        return $date;
    }

    private function parseDate(string $value): ?CarbonImmutable
    {
        foreach (['d/m/Y', 'Y-m-d'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, $value);
            } catch (\Throwable) {
                $date = null;
            }

            if ($date instanceof CarbonImmutable && $date->format($format) === $value) {
                return $date;
            }
        }

        // Jour et mois sur un chiffre : 5/3/1980.
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $parts) === 1 && checkdate((int) $parts[2], (int) $parts[1], (int) $parts[3])) {
            return CarbonImmutable::create((int) $parts[3], (int) $parts[2], (int) $parts[1]);
        }

        return null;
    }

    /**
     * @return array<string, int>
     */
    private function agencies(): array
    {
        return $this->agencies ??= Agency::query()->orderBy('code')->pluck('id', 'code')
            ->mapWithKeys(fn (int $id, string $code): array => [mb_strtoupper($code) => $id])->all();
    }
}
