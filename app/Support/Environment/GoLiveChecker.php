<?php

declare(strict_types=1);

namespace App\Support\Environment;

use App\Models\Agency;
use App\Models\KpiMonthlyVehicle;
use App\Models\SequenceSeries;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use App\Settings\ContractSettings;
use App\Settings\StorageSettings;
use App\Support\Authorization\Role;
use App\Support\Sequences\Series;
use App\Support\Sequences\SeriesFormat;
use Spatie\Permission\Models\Role as RoleModel;
use Throwable;

/**
 * Contrôles propres à la mise en production (phase 10, lot L8, D103), ajoutés par
 * « aviator:check-environment --go-live » : ils n'ont de sens que sur la base qui va
 * servir. Chaque ligne est OK ou ERREUR ; aucune donnée personnelle n'est affichée
 * (des nombres et des codes seulement).
 */
final class GoLiveChecker
{
    /** Adresses des comptes et des fiches de développement (DevSampleDataSeeder, recette visuelle, répétition). */
    public const DEV_EMAIL_PATTERNS = ['%.test', 'qa.ui.%', '%@example.%'];

    public function __construct(
        private readonly StorageSettings $storage,
        private readonly ContractSettings $contracts,
    ) {}

    /**
     * @return list<CheckResult>
     */
    public function run(): array
    {
        return [
            $this->developmentAccounts(),
            $this->sampleData(),
            $this->superAdmin(),
            $this->numbering(),
            $this->quota(),
            $this->statistics(),
            $this->contractTemplate(),
        ];
    }

    private function developmentAccounts(): CheckResult
    {
        $check = 'Comptes de développement';
        $count = User::query()->where(function ($query): void {
            foreach (self::DEV_EMAIL_PATTERNS as $pattern) {
                $query->orWhere('email', 'like', $pattern);
            }
        })->count();

        return $count === 0
            ? CheckResult::ok($check, 'Aucun')
            : CheckResult::error($check, "{$count} compte(s) en .test, qa.ui.* ou example.*", 'Production : base neuve, sans compte de développement ni de recette visuelle. Supprimer ces comptes ou repartir d\'une base vierge (docs/mise_en_production.md §3).');
    }

    private function sampleData(): CheckResult
    {
        $check = 'Données d\'exemple (DevSampleDataSeeder)';
        $agencies = Agency::query()->where('email', 'like', '%.test')->count();
        $suppliers = Supplier::query()->where(fn ($query) => $query->where('email', 'like', '%.test')->orWhere('name', 'like', '%(fictif)%'))->count();

        return $agencies + $suppliers === 0
            ? CheckResult::ok($check, 'Aucune')
            : CheckResult::error($check, "{$agencies} agence(s) et {$suppliers} fournisseur(s) fictifs", 'Le jeu d\'exemple du poste ne doit jamais atteindre la production : repartir d\'une base vierge (migrate, db:seed des données de référence seulement).');
    }

    private function superAdmin(): CheckResult
    {
        $check = 'Super admin actif avec double authentification';
        // Profils absents (base sans aviator:sync-permissions) : aucun super admin possible.
        $count = RoleModel::query()->where('name', Role::SuperAdmin->value)->exists()
            ? User::query()->role(Role::SuperAdmin->value)->where('is_active', true)->whereNotNull('app_authentication_secret')->count()
            : 0;

        return $count > 0
            ? CheckResult::ok($check, "{$count} compte(s)")
            : CheckResult::error($check, 'Aucun', 'php artisan aviator:create-super-admin, puis activer la double authentification à la première connexion (Q2).');
    }

    /**
     * Format de numérotation validé (D27) : l'année dans le numéro ou une remise à zéro
     * annuelle exigent une confirmation du cabinet enregistrée (ChangeSeriesFormat).
     */
    private function numbering(): CheckResult
    {
        $check = 'Numérotation des factures et des avoirs';
        $formats = [];
        $problems = [];

        foreach (array_filter(Series::cases(), fn (Series $series): bool => $series->isFiscal()) as $series) {
            // Série jamais utilisée : format par défaut (SequenceSeries::ensure), celui de la v1.0 validée.
            $row = SequenceSeries::query()->where('code', $series->value)->first();

            try {
                $format = $row === null ? $series->defaultFormat() : new SeriesFormat($row->prefix, $row->template, $row->padding, $row->reset_period);
            } catch (Throwable) {
                $problems[] = "format de la série {$series->value} invalide";

                continue;
            }

            $formats[] = $format->skeleton();

            if ($format->hasYear() && $row?->year_format_reference_id === null) {
                $problems[] = "année dans le numéro ({$series->value}) sans confirmation du cabinet";
            }

            if ($format->resetsYearly() && $row?->yearly_reset_reference_id === null) {
                $problems[] = "remise à zéro annuelle ({$series->value}) sans confirmation du cabinet";
            }
        }

        return $problems === []
            ? CheckResult::ok($check, implode(', ', $formats))
            : CheckResult::error($check, ucfirst(implode(' ; ', $problems)), 'Revenir au format validé (AVI-{SEQUENCE}, AV-{SEQUENCE}) par aviator:numbering, ou verser la confirmation du cabinet (Q87).');
    }

    private function quota(): CheckResult
    {
        $check = 'Quota d\'espace de l\'hébergement (Q108)';
        $quota = $this->storage->quota_mb;

        return $quota !== null && $quota > 0
            ? CheckResult::ok($check, number_format($quota, 0, ',', "\u{202F}").' Mo')
            : CheckResult::error($check, 'Non saisi', 'Paramétrage › Espace de stockage : saisir le quota du contrat Oxahost, pour que l\'alerte d\'espace fonctionne (D94).');
    }

    private function statistics(): CheckResult
    {
        $check = 'Agrégat des statistiques';
        $vehicles = Vehicle::query()->withoutGlobalScopes()->count();
        $rows = KpiMonthlyVehicle::query()->withoutGlobalScopes()->count();

        return match (true) {
            $vehicles === 0 => CheckResult::ok($check, 'Aucun véhicule encore saisi'),
            $rows > 0 => CheckResult::ok($check, "{$rows} ligne(s) pour {$vehicles} véhicule(s)"),
            default => CheckResult::error($check, "Vide pour {$vehicles} véhicule(s)", 'php artisan aviator:stats:rebuild (après la reprise des données, docs/reprise/procedure_bascule.md §5).'),
        };
    }

    /** Modèle de contrat validé par le conseil juridique (Q15) ; par défaut bloquant (Q113). */
    private function contractTemplate(): CheckResult
    {
        $check = 'Modèle de contrat validé (Q15, Q113)';

        return $this->contracts->template_validated
            ? CheckResult::ok($check, 'Validé')
            : CheckResult::error($check, 'Non validé : chaque PDF porte « Modèle non validé »', 'Verser l\'avis du conseil juridique, puis Paramétrage › Contrats : « Modèle de contrat et conditions générales validés ». TODO(Q113) : la direction peut décider d\'ouvrir sans.');
    }
}
