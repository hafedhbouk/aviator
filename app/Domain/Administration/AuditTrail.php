<?php

declare(strict_types=1);

namespace App\Domain\Administration;

use App\Enums\AuditCategory;
use App\Models\ApprovalRequest;
use App\Models\CashSession;
use App\Models\ClosingCheckAcknowledgement;
use App\Models\CreditNoteSettlement;
use App\Models\Deposit;
use App\Models\DepositMovement;
use App\Models\ElectronicInvoiceSubmission;
use App\Models\Expense;
use App\Models\ExportPeriod;
use App\Models\FinancingInstallment;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\InvoiceLineJustification;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentReminder;
use App\Models\User;
use App\Models\VehicleFinancing;
use App\Support\Audit\SubjectNames;
use App\Support\Authorization\Permission;
use App\Support\Files\SpreadsheetWriters;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Activitylog\Models\Activity;

/**
 * Lecture du journal d'audit (BO-Audit, J-04, J-05, D92) : classement des entrées par type,
 * filtre correspondant, présentation d'une entrée. Une seule source pour la pastille d'une
 * ligne et pour le filtre : chaque type est une règle, essayée dans l'ordre de RULES_ORDER ;
 * une entrée prend le premier type dont la règle la retient, et le filtre d'un type exclut
 * les entrées retenues par un type précédent.
 */
final class AuditTrail
{
    /** Ordre d'application des règles ; « Modification » reçoit le reste. */
    private const RULES_ORDER = [
        AuditCategory::CustomerData,
        AuditCategory::AccessDenied,
        AuditCategory::Approval,
        AuditCategory::Rights,
        AuditCategory::Finance,
        AuditCategory::Security,
    ];

    public const ACCESS_DENIED_EVENTS = ['access_denied', 'push_endpoint_refused', 'login_failed', 'login_lockout', 'login_throttled'];

    public const RIGHTS_EVENTS = [
        'role_changed', 'user_deactivated', 'user_reactivated', 'agency_assignment_created',
        'agency_assignment_revoked', 'two_factor_reset', 'super_admin_created', 'password_reset_link_sent',
    ];

    public const FINANCE_SUBJECTS = [
        Invoice::class, InvoiceLine::class, InvoiceLineJustification::class, CreditNoteSettlement::class,
        Payment::class, PaymentAllocation::class, PaymentReminder::class, Deposit::class, DepositMovement::class,
        CashSession::class, Expense::class, ExportPeriod::class, ClosingCheckAcknowledgement::class,
        FinancingInstallment::class, VehicleFinancing::class, ElectronicInvoiceSubmission::class,
    ];

    public const FINANCE_EVENTS = ['export_downloaded'];

    /** Lignes par page de la liste. */
    public const PAGE = 50;

    /** Lignes au plus dans un export. */
    public const EXPORT_MAX = 50000;

    public function categoryOf(Activity $entry): AuditCategory
    {
        foreach (self::RULES_ORDER as $category) {
            if ($this->matches($category, $entry)) {
                return $category;
            }
        }

        return AuditCategory::Change;
    }

    /**
     * Entrées du journal, les plus récentes d'abord, filtrées.
     *
     * @return Builder<Activity>
     */
    public function query(?AuditCategory $category = null, ?int $causerId = null, ?CarbonImmutable $day = null): Builder
    {
        $query = Activity::query()->with(['causer', 'subject'])->latest('id');

        if ($category !== null) {
            $this->scope($query, $category);
        }

        if ($causerId !== null) {
            $query->where('causer_type', (new User)->getMorphClass())->where('causer_id', $causerId);
        }

        if ($day !== null) {
            $query->whereBetween('created_at', [$day->startOfDay(), $day->endOfDay()]);
        }

        return $query;
    }

    /**
     * @param  Builder<Activity>  $query
     */
    private function scope(Builder $query, AuditCategory $category): void
    {
        foreach (self::RULES_ORDER as $earlier) {
            if ($earlier === $category) {
                break;
            }

            $query->whereNot(fn (Builder $q) => $this->rule($q, $earlier));
        }

        if ($category === AuditCategory::Change) {
            foreach (self::RULES_ORDER as $rule) {
                $query->whereNot(fn (Builder $q) => $this->rule($q, $rule));
            }

            return;
        }

        $query->where(fn (Builder $q) => $this->rule($q, $category));
    }

    /**
     * Règle d'un type, en requête.
     *
     * @param  Builder<Activity>  $q
     */
    private function rule(Builder $q, AuditCategory $category): void
    {
        // Chaque comparaison est précédée de whereNotNull : une colonne vide rend la règle
        // fausse, jamais inconnue (NULL), sinon la négation des types précédents l'exclurait.
        $in = fn (Builder $w, string $column, array $values) => $w->whereNotNull($column)->whereIn($column, $values);

        match ($category) {
            AuditCategory::CustomerData => $in($q, 'log_name', ['customer_access']),
            AuditCategory::AccessDenied => $in($q, 'event', self::ACCESS_DENIED_EVENTS),
            AuditCategory::Approval => $in($q, 'subject_type', [(new ApprovalRequest)->getMorphClass()]),
            AuditCategory::Rights => $q->where(fn (Builder $w) => $in($w, 'event', self::RIGHTS_EVENTS))
                ->orWhere(fn (Builder $w) => $in($in($w, 'log_name', ['audit']), 'subject_type', [(new User)->getMorphClass()])),
            AuditCategory::Finance => $q->where(fn (Builder $w) => $in($w, 'subject_type', self::financeMorphs()))
                ->orWhere(fn (Builder $w) => $in($w, 'event', self::FINANCE_EVENTS)),
            AuditCategory::Security => $in($q, 'log_name', ['security']),
            AuditCategory::Change => $q,
        };
    }

    /**
     * Même règle, sur une entrée lue (pastille d'une ligne).
     */
    private function matches(AuditCategory $category, Activity $entry): bool
    {
        $event = (string) $entry->event;

        return match ($category) {
            AuditCategory::CustomerData => $entry->log_name === 'customer_access',
            AuditCategory::AccessDenied => in_array($event, self::ACCESS_DENIED_EVENTS, true),
            AuditCategory::Approval => $entry->subject_type === (new ApprovalRequest)->getMorphClass(),
            AuditCategory::Rights => in_array($event, self::RIGHTS_EVENTS, true)
                || ($entry->log_name === 'audit' && $entry->subject_type === (new User)->getMorphClass()),
            AuditCategory::Finance => in_array($entry->subject_type, self::financeMorphs(), true) || in_array($event, self::FINANCE_EVENTS, true),
            AuditCategory::Security => $entry->log_name === 'security',
            AuditCategory::Change => true,
        };
    }

    /**
     * Export des entrées filtrées (XLSX), super admin seul, journalisé (D92). Le contenu
     * des propriétés n'est pas exporté : date, auteur, type, opération, objet, adresse IP,
     * appareil. Les plus récentes d'abord, au plus EXPORT_MAX lignes.
     *
     * @return array{path: string, name: string, count: int}
     *
     * @throws AuthorizationException
     */
    public function export(User $actor, ?AuditCategory $category = null, ?int $causerId = null, ?CarbonImmutable $day = null): array
    {
        if (! $actor->can(Permission::AuditView->value)) {
            throw new AuthorizationException('Export du journal réservé au super admin.');
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'audit');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['Date', 'Utilisateur', 'Type', 'Opération', 'Objet', 'Adresse IP', 'Appareil']));
        $count = 0;

        // Par lots : cursor() ignore with(), donc une requête par ligne pour l'auteur (60 s pour
        // 17 000 lignes). L'objet n'est pas lu : son type et son numéro suffisent.
        $entries = $this->query($category, $causerId, $day)->without('subject')->lazyByIdDesc(1000)->take(self::EXPORT_MAX);

        foreach ($entries as $entry) {
            $writer->addRow(Row::fromValues([
                $entry->created_at?->timezone('Africa/Tunis')->format('d/m/Y H:i:s') ?? '',
                $this->causerName($entry),
                $this->categoryOf($entry)->label(),
                $this->operation($entry),
                $this->subjectLabel($entry) ?? '',
                (string) ($entry->getAttribute('ip_address') ?? ''),
                (string) ($entry->getAttribute('device') ?? ''),
            ]));
            $count++;
        }

        SpreadsheetWriters::close($writer);

        activity('audit')
            ->causedBy($actor)
            ->event('audit_exported')
            ->withProperties([
                'category' => $category?->value,
                'causer_id' => $causerId,
                'day' => $day?->toDateString(),
                'rows' => $count,
            ])
            ->log('Export du journal d\'audit');

        return ['path' => $path, 'name' => 'journal-audit-'.CarbonImmutable::now()->format('Ymd-Hi').'.xlsx', 'count' => $count];
    }

    /**
     * Libellé de l'opération : description de l'entrée, en français pour les créations,
     * modifications et suppressions des modèles journalisés (AuditsChanges).
     */
    public function operation(Activity $entry): string
    {
        return match ((string) $entry->description) {
            'created' => 'Création',
            'updated' => 'Modification',
            'deleted' => 'Suppression',
            default => (string) $entry->description,
        };
    }

    public function causerName(Activity $entry): string
    {
        $causer = $entry->causer;

        return $causer instanceof User ? $causer->name : 'Système ou console';
    }

    /**
     * Champs modifiés (avant, après) d'une entrée, pour x-av.diff-table : propriétés « old »
     * et « attributes » des modèles journalisés et des réglages. Valeurs en texte.
     *
     * @return list<array{field: string, before: string, after: string}>
     */
    public function changes(Activity $entry): array
    {
        $old = $entry->properties['old'] ?? [];
        $new = $entry->properties['attributes'] ?? [];

        if (! is_array($old) || ! is_array($new)) {
            return [];
        }

        $rows = [];

        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $field) {
            $rows[] = [
                'field' => (string) $field,
                'before' => self::text($old[$field] ?? null),
                'after' => self::text($new[$field] ?? null),
            ];
        }

        return $rows;
    }

    /**
     * Autres propriétés de l'entrée (contexte : filtres d'un export, sessions coupées, motif),
     * en texte, hors avant et après.
     *
     * @return list<array{key: string, value: string}>
     */
    public function context(Activity $entry): array
    {
        $rows = [];

        foreach ($entry->properties->except(['old', 'attributes'])->all() as $key => $value) {
            $rows[] = ['key' => (string) $key, 'value' => self::text($value)];
        }

        return $rows;
    }

    /**
     * Objet de l'entrée : type en français et numéro.
     */
    public function subjectLabel(Activity $entry): ?string
    {
        if ($entry->subject_type === null) {
            return null;
        }

        return SubjectNames::of($entry->subject_type).' n° '.$entry->subject_id;
    }

    /**
     * @return list<string>
     */
    private static function financeMorphs(): array
    {
        // Une seule fois : appelé pour chaque ligne d'un export.
        static $morphs = null;

        return $morphs ??= array_map(fn (string $class): string => (new $class)->getMorphClass(), self::FINANCE_SUBJECTS);
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            $value === null => '—',
            is_bool($value) => $value ? 'oui' : 'non',
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
    }
}
