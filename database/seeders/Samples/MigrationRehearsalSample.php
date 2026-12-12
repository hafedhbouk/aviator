<?php

declare(strict_types=1);

namespace Database\Seeders\Samples;

use App\Enums\VehicleStatus;
use App\Models\Agency;
use App\Models\Option;
use App\Models\PaymentMethod;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VehicleCategory;
use App\Support\Authorization\Role;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Jeu FICTIF de répétition de la reprise (phase 10, lot L5, D104) : les six fichiers aux
 * modèles de docs/reprise/modeles_fichiers.md (clients, véhicules, financements, contrats en
 * cours, cautions, impayés), en CSV séparé par « ; », et `attendus.json`, les totaux que le
 * rapprochement doit donner une fois tout importé (Reconciliation::summary).
 *
 * Données inventées et déterministes (graine fixe) : aucun nom, numéro ni plaque réel.
 * Dates relatives au jour de la génération : à importer le jour même.
 *
 * prepare() complète le paramétrage d'une base vierge (catégories, fournisseurs, option tarifée,
 * super admin de répétition) : jamais hors du poste ou des tests.
 */
final class MigrationRehearsalSample
{
    public const REHEARSAL_EMAIL = 'repetition.reprise@aviator.test';

    private const FIRST_NAMES = ['Amel', 'Sami', 'Leila', 'Karim', 'Nour', 'Hichem', 'Ines', 'Walid', 'Rim', 'Anis', 'Sonia', 'Fares'];

    private const LAST_NAMES = ['Ben Salah', 'Trabelsi', 'Gharbi', 'Jaziri', 'Mansouri', 'Ayari', 'Chaabane', 'Dridi', 'Hamdi', 'Karoui'];

    private const MODELS = [['Renault', 'Clio'], ['Peugeot', '208'], ['Hyundai', 'i10'], ['Kia', 'Picanto'], ['Dacia', 'Logan'], ['Seat', 'Ibiza']];

    /** Mode de la caution du fichier => code du mode de paiement de l'application. */
    private const DEPOSIT_MODES = ['especes' => 'cash', 'cheque' => 'cheque', 'carte' => 'card'];

    public function __construct(
        private readonly int $customers = 1000,
        private readonly int $vehicles = 50,
        private readonly int $contracts = 30,
        private readonly int $receivables = 100,
    ) {
        if ($contracts > $vehicles - 2 || $contracts > intdiv($customers * 9, 10) || $vehicles < 4) {
            throw new RuntimeException('Jeu incohérent : il faut au moins 4 véhicules, plus de véhicules que de contrats (+2 en maintenance), et assez de particuliers.');
        }
    }

    /**
     * Paramétrage minimal d'une base vierge, sans rien modifier d'existant : catégories,
     * fournisseurs nommés dans les fichiers, siège enfant tarifé, super admin de répétition.
     */
    public function prepare(): User
    {
        foreach ([['ECO', 'Économique'], ['SUV', 'SUV compact']] as [$code, $name]) {
            VehicleCategory::query()->firstOrCreate(['code' => $code], ['name' => $name, 'is_active' => true, 'deposit_amount' => '500.000']);
        }

        foreach ([['garage', 'Concessionnaire Répétition'], ['insurer', 'Assurances Répétition'], ['leasing_company', 'Leasing Répétition'], ['bank', 'Banque Répétition']] as [$type, $name]) {
            Supplier::query()->firstOrCreate(['name' => $name], ['type' => $type, 'is_active' => true]);
        }

        $seat = Option::query()->where('code', 'CHILD_SEAT')->first();
        if ($seat !== null && $seat->tax_code_id !== null && ($seat->amount === null || ! $seat->is_active)) {
            $seat->forceFill(['amount' => '5.000', 'is_active' => true])->save();
        }

        PaymentMethod::query()->whereIn('code', array_values(self::DEPOSIT_MODES))->update(['is_active' => true]);
        Artisan::call('aviator:sync-permissions');

        $user = User::query()->firstOrCreate(['email' => self::REHEARSAL_EMAIL], [
            'name' => 'Répétition de la reprise',
            'password' => Str::password(32),
            'is_active' => true,
        ]);
        $user->syncRoles([Role::SuperAdmin->value]);

        return $user;
    }

    /**
     * Écrit les fichiers dans le dossier et renvoie leurs chemins, par type, dans l'ordre d'import.
     *
     * @return array{files: array<string, string>, expected: array<string, mixed>}
     */
    public function write(string $directory): array
    {
        mt_srand(20261212);
        File::ensureDirectoryExists($directory);

        $now = CarbonImmutable::now((string) config('app.timezone'));
        $agencies = Agency::query()->where('is_active', true)->orderBy('code')->pluck('code')->all();
        $categories = VehicleCategory::query()->where('is_active', true)->orderBy('code')->pluck('code')->all();
        $methods = PaymentMethod::query()->pluck('name', 'code')->all();
        $seat = Option::query()->where('code', 'CHILD_SEAT')->where('is_active', true)->whereNotNull('amount')->exists();

        if ($agencies === [] || $categories === []) {
            throw new RuntimeException('Il faut des agences et des catégories actives (lancez d\'abord le paramétrage : --setup).');
        }

        $expected = ['vehicles' => [], 'contracts' => [], 'deposits' => [], 'receivables' => []];

        // --- Clients : 90 % de particuliers (pièce et permis), 10 % d'entreprises. ----------
        $customers = [];
        $individuals = [];
        for ($i = 1; $i <= $this->customers; $i++) {
            $company = $i % 10 === 0;
            $agency = $agencies[$i % count($agencies)];
            $row = [
                'type' => $company ? 'entreprise' : 'particulier',
                'prenom' => $company ? '' : self::FIRST_NAMES[$i % count(self::FIRST_NAMES)],
                'nom' => $company ? '' : self::LAST_NAMES[intdiv($i, count(self::FIRST_NAMES)) % count(self::LAST_NAMES)].' '.$i,
                'raison_sociale' => $company ? 'Société Répétition '.$i : '',
                'matricule_fiscal' => $company ? sprintf('%07d/A/M/000', 1000000 + $i) : '',
                'date_naissance' => $company ? '' : $now->subYears(25 + $i % 30)->subDays($i % 300)->format('d/m/Y'),
                'telephone' => sprintf('+216 9%d %03d %03d', $i % 9, intdiv($i, 1000) % 1000, $i % 1000),
                'email' => 'client'.$i.'@repetition.test',
                'ville' => 'Ville '.$agency,
                'pays' => 'TN',
                'type_piece' => $company ? '' : 'cin',
                'numero_piece' => $company ? '' : sprintf('%08d', 10000000 + $i),
                'numero_permis' => $company ? '' : 'PR-'.$i,
                'date_permis' => $company ? '' : $now->subYears(5 + $i % 10)->format('d/m/Y'),
                'agence_origine' => $agency,
                'source' => 'reprise',
            ];
            $customers[] = $row;
            if (! $company) {
                $individuals[] = $row;
            }
        }

        // --- Véhicules : deux en maintenance, 20 % en leasing, 10 % à crédit. -----------------
        $vehicles = [];
        $financings = [];
        for ($i = 1; $i <= $this->vehicles; $i++) {
            $agency = $agencies[$i % count($agencies)];
            [$brand, $model] = self::MODELS[$i % count(self::MODELS)];
            $mode = $i % 10 === 3 ? 'credit' : ($i % 5 === 1 ? 'leasing' : 'comptant');
            $maintenance = $i <= 2;
            $acquired = $now->subMonths(6 + $i % 30)->startOfMonth()->addDays(9);
            $vehicles[] = [
                'reference_origine' => 'VH-R-'.$i, 'immatriculation' => (200 + $i).' TU '.(5000 + $i), 'numero_chassis' => sprintf('VFREP%012d', $i),
                'code_interne' => '', 'categorie' => $categories[$i % count($categories)], 'marque' => $brand, 'modele' => $model,
                'annee' => (string) $acquired->year, 'couleur' => 'Blanc', 'carburant' => 'Essence', 'boite' => 'manuelle',
                'agence_rattachement' => $agency, 'kilometrage' => (string) (20000 + $i * 731), 'date_acquisition' => $acquired->format('d/m/Y'),
                'fournisseur_acquisition' => 'Concessionnaire Répétition', 'mode_financement' => $mode,
                'prix_achat_ht' => $mode === 'comptant' ? '48000,000' : '', 'apport' => '', 'duree_detention_mois' => '',
                'statut' => $maintenance ? 'maintenance' : 'disponible', 'motif_indisponibilite' => '',
                'assurance_compagnie' => 'Assurances Répétition', 'assurance_police' => 'POL-R-'.$i,
                'assurance_debut' => $now->subMonths(2)->format('d/m/Y'), 'assurance_fin' => $now->addMonths(10)->format('d/m/Y'),
                'assurance_montant_ttc' => '1200,000', 'visite_technique_fin' => $now->addMonths(8)->format('d/m/Y'),
                'vignette_fin' => $now->addMonths(4)->format('d/m/Y'), 'carte_grise_reference' => 'CG-R-'.$i,
            ];

            $status = $maintenance ? VehicleStatus::Unavailable : VehicleStatus::Available;
            $expected['vehicles'][$agency][$status->value] = ($expected['vehicles'][$agency][$status->value] ?? 0) + 1;

            $first = $acquired->addMonth()->startOfMonth();
            if ($mode === 'leasing') {
                $financings[] = [
                    'reference_origine' => 'LS-R-'.$i, 'immatriculation' => (200 + $i).' TU '.(5000 + $i), 'type' => 'leasing',
                    'organisme' => 'Leasing Répétition', 'date_debut' => $acquired->format('d/m/Y'), 'date_fin' => $first->addMonths(35)->format('d/m/Y'),
                    'date_premiere_echeance' => $first->format('d/m/Y'), 'nombre_echeances' => '36', 'apport' => '8000',
                    'loyer_ht' => '1200,000', 'loyer_ttc' => '1428,000', 'valeur_residuelle' => '5000', 'capital_emprunte' => '', 'taux_interet' => '',
                    'date_levee_option' => '',
                ];
            } elseif ($mode === 'credit') {
                $financings[] = [
                    'reference_origine' => 'CR-R-'.$i, 'immatriculation' => (200 + $i).' TU '.(5000 + $i), 'type' => 'credit',
                    'organisme' => 'Banque Répétition', 'date_debut' => $acquired->format('d/m/Y'), 'date_fin' => '',
                    'date_premiere_echeance' => $first->format('d/m/Y'), 'nombre_echeances' => '48', 'apport' => '', 'loyer_ht' => '', 'loyer_ttc' => '',
                    'valeur_residuelle' => '', 'capital_emprunte' => '40000', 'taux_interet' => '9,25', 'date_levee_option' => '',
                ];
            }
        }

        // --- Contrats en cours : véhicules disponibles, un particulier chacun. ------------------
        $contracts = [];
        $deposits = [];
        $modes = array_keys(self::DEPOSIT_MODES);
        for ($i = 1; $i <= $this->contracts; $i++) {
            $vehicle = $vehicles[$i + 1];
            $customer = $individuals[$i - 1];
            $agency = $vehicle['agence_rattachement'];
            $departure = $now->subDays(1 + $i % 9)->setTime(9 + $i % 8, 0);
            $return = $now->addDays(1 + $i % 6)->setTime(10, 0);
            $nights = (int) ceil($departure->diffInMinutes($return) / 1440);

            $contracts[] = [
                'reference_origine' => 'CT-R-'.$i, 'agence_depart' => $agency, 'agence_retour' => '', 'immatriculation' => $vehicle['immatriculation'],
                'client_numero_piece' => $customer['numero_piece'], 'client_matricule_fiscal' => '', 'conducteur_numero_permis' => $customer['numero_permis'],
                'date_heure_depart' => $departure->format('d/m/Y H:i'), 'date_heure_retour_prevu' => $return->format('d/m/Y H:i'),
                'kilometrage_depart' => $vehicle['kilometrage'], 'carburant_depart' => '8', 'tarif_journalier_ht' => '80,000',
                'montant_location_ht' => (80 * $nights).',000', 'remise_ht' => '', 'options' => $seat && $i % 4 === 0 ? 'CHILD_SEAT:1' : '',
                'kilometrage_illimite' => 'oui', 'km_inclus_par_jour' => '', 'caution_prevue' => '500',
                'deja_encaisse' => $i % 3 === 0 ? '200' : '', 'deja_encaisse_mode' => $i % 3 === 0 ? 'especes' : '',
                'deja_encaisse_reference' => $i % 3 === 0 ? 'REC-R-'.$i : '', 'deja_encaisse_date' => $i % 3 === 0 ? $departure->format('d/m/Y') : '',
            ];

            $expected['vehicles'][$agency][VehicleStatus::Available->value]--;
            $expected['vehicles'][$agency][VehicleStatus::Rented->value] = ($expected['vehicles'][$agency][VehicleStatus::Rented->value] ?? 0) + 1;
            $expected['contracts'][$agency] = ($expected['contracts'][$agency] ?? 0) + 1;

            $mode = $modes[$i % count($modes)];
            $amount = Money::of((string) (400 + 100 * ($i % 3)));
            $deposits[] = [
                'reference_origine' => 'CAU-R-'.$i, 'contrat_reference_origine' => 'CT-R-'.$i, 'montant' => $amount->toDecimalString(), 'mode' => $mode,
                'reference_paiement' => match ($mode) {
                    'cheque' => 'CHQ-'.(1000 + $i), 'carte' => 'AUT-'.(500000 + $i), default => ''
                },
                'banque' => $mode === 'cheque' ? 'Banque Répétition' : '', 'date_reception' => $departure->format('d/m/Y'),
            ];
            $method = (string) $methods[self::DEPOSIT_MODES[$mode]];
            $previous = $expected['deposits'][$method] ?? ['count' => 0, 'amount' => '0.000'];
            $expected['deposits'][$method] = ['count' => $previous['count'] + 1, 'amount' => Money::of($previous['amount'])->plus($amount)->toDecimalString()];
        }

        // --- Impayés : créances reprises, réparties sur les agences. ---------------------------
        $receivables = [];
        for ($i = 1; $i <= $this->receivables; $i++) {
            $customer = $customers[($i * 7) % count($customers)];
            $agency = $agencies[$i % count($agencies)];
            $total = Money::of((string) (300 + ($i * 37) % 900).'.500');
            $due = Money::of((string) (100 + ($i * 13) % 200).'.250');
            $receivables[] = [
                'reference_origine' => 'FA-R-'.$i, 'date_facture' => $now->subDays(20 + $i)->format('d/m/Y'), 'agence' => $agency,
                'client_numero_piece' => $customer['numero_piece'], 'client_matricule_fiscal' => $customer['matricule_fiscal'],
                'montant_ttc' => $total->toDecimalString(), 'reste_du' => $due->toDecimalString(), 'echeance' => $now->subDays(5 + $i)->format('d/m/Y'),
                'commentaire' => '',
            ];
            $previous = $expected['receivables'][$agency] ?? ['count' => 0, 'remaining' => '0.000'];
            $expected['receivables'][$agency] = ['count' => $previous['count'] + 1, 'remaining' => Money::of($previous['remaining'])->plus($due)->toDecimalString()];
        }

        foreach ($expected['vehicles'] as $agency => $statuses) {
            $statuses = array_filter($statuses, fn (int $count): bool => $count > 0);
            ksort($statuses);
            $expected['vehicles'][$agency] = $statuses;
        }

        foreach ($expected as $section => $rows) {
            ksort($rows);
            $expected[$section] = $rows;
        }

        $files = [
            'customers' => $this->csv($directory.'/clients.csv', $customers),
            'vehicles' => $this->csv($directory.'/vehicules.csv', $vehicles),
            'financings' => $this->csv($directory.'/financements.csv', $financings),
            'active_contracts' => $this->csv($directory.'/contrats_en_cours.csv', $contracts),
            'deposits' => $this->csv($directory.'/cautions.csv', $deposits),
            'receivables' => $this->csv($directory.'/impayes.csv', $receivables),
        ];

        File::put($directory.'/attendus.json', json_encode($expected, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return ['files' => $files, 'expected' => $expected];
    }

    /**
     * @param  list<array<string, string>>  $rows
     */
    private function csv(string $path, array $rows): string
    {
        $lines = [];

        if ($rows !== []) {
            $lines[] = implode(';', array_keys($rows[0]));
            foreach ($rows as $row) {
                $lines[] = implode(';', array_map(fn (string $value): string => str_replace(';', ',', $value), $row));
            }
        }

        File::put($path, implode("\n", $lines)."\n");

        return $path;
    }
}
