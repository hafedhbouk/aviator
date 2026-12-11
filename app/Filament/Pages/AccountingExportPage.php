<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\AccountingExport\Actions\AcknowledgeClosingCheck;
use App\Domain\AccountingExport\Actions\ClosePeriod;
use App\Domain\AccountingExport\Actions\GenerateJournal;
use App\Domain\AccountingExport\Actions\ReopenPeriod;
use App\Domain\AccountingExport\ClosingCheck;
use App\Domain\AccountingExport\ClosingChecks;
use App\Domain\AccountingExport\Exceptions\ExportPeriodException;
use App\Domain\AccountingExport\ExportMonth;
use App\Domain\AccountingExport\ExportOverview;
use App\Enums\AccountingJournal;
use App\Enums\ClosingCheckState;
use App\Enums\ExportFormat;
use App\Enums\ExportPeriodStatus;
use App\Filament\Resources\ApprovalRequests\ApprovalRequestResource;
use App\Filament\Resources\Deposits\DepositResource;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\Agency;
use App\Models\ExportFile;
use App\Models\ExportPeriod;
use App\Models\User;
use App\Support\Ui\Format;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\URL as SignedUrls;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use Livewire\Attributes\Url;

/**
 * « Exports comptables » (BO-Exports, H-01 à H-06, D71 à D75) : contrôles avant clôture
 * avec action directe, aperçu et téléchargement des cinq journaux du mois (agence ou
 * consolidé, XLSX ou CSV, lien signé et journalisé), clôture de la période, réouverture par
 * le super admin, historique. Admin et super admin. Aucune règle ici : GenerateJournal,
 * ClosingChecks, ClosePeriod, ReopenPeriod et ExportOverview décident.
 */
class AccountingExportPage extends Page
{
    protected string $view = 'filament.pages.accounting-exports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentArrowDown;

    protected static ?string $navigationLabel = 'Exports comptables';

    protected static ?string $title = 'Exports comptables';

    protected static ?string $slug = 'facturation/exports';

    /** Mois affiché, `AAAA-MM` ; par défaut le dernier mois terminé. */
    #[Url(as: 'mois')]
    public ?string $month = null;

    #[Url(as: 'journal')]
    public string $journal = 'sales';

    /** Agence des journaux ; vide = consolidé (4 agences, D75). */
    #[Url(as: 'agence')]
    public ?int $agency = null;

    /** Case « J'ai transmis les journaux… » de la clôture (D73). */
    public bool $confirmed = false;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('viewAny', ExportPeriod::class);
    }

    public function mount(): void
    {
        $this->month = $this->exportMonth()->key();
        $this->journal = AccountingJournal::tryFrom($this->journal)->value ?? AccountingJournal::Sales->value;
    }

    public function getTitle(): string
    {
        return 'Exports · '.$this->monthLabel();
    }

    public function getHeading(): Htmlable
    {
        return new HtmlString(Blade::render(
            '<span class="inline-flex flex-wrap items-center gap-3">{{ $title }} <x-av.badge :status="$status" class="text-label" /></span>',
            ['title' => $this->getTitle(), 'status' => $this->status()],
        ));
    }

    public function getSubheading(): string
    {
        return 'Pas de comptabilité dans l\'application : ces journaux alimentent le logiciel de l\'expert-comptable (module H)';
    }

    /**
     * Sélecteur des trois derniers mois terminés (▣ : période clôturée).
     *
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        $overview = app(ExportOverview::class);

        return array_map(function (CarbonImmutable $month) use ($overview): Action {
            $key = $month->format('Y-m');
            $closed = $overview->status(ExportMonth::of($key)) === ExportPeriodStatus::Closed;

            return Action::make('month'.$month->format('Ym'))
                ->label(($closed ? '▣ ' : '').ucfirst((string) $month->locale('fr')->monthName))
                ->color($key === $this->month ? 'primary' : 'gray')
                ->outlined($key === $this->month)
                ->extraAttributes(['aria-pressed' => $key === $this->month ? 'true' : 'false'])
                ->action(fn () => $this->selectMonth($key));
        }, $overview->recentMonths());
    }

    public function selectMonth(string $month): void
    {
        $this->month = $month;
        $this->confirmed = false;
        $this->exportMonth();
    }

    public function updatedMonth(): void
    {
        $this->confirmed = false;
        $this->exportMonth();
    }

    public function selectJournal(string $journal): void
    {
        $this->journal = (AccountingJournal::tryFrom($journal) ?? AccountingJournal::Sales)->value;
    }

    public function provisionalFormat(): bool
    {
        return (bool) config('aviator.exports.provisional_format', true);
    }

    public function monthLabel(): string
    {
        return $this->exportMonth()->from->locale('fr')->isoFormat('MMMM YYYY');
    }

    public function status(): ExportPeriodStatus
    {
        return app(ExportOverview::class)->status($this->exportMonth());
    }

    public function period(): ?ExportPeriod
    {
        return app(ExportOverview::class)->period($this->exportMonth())?->loadMissing(['closedBy', 'reopenedBy']);
    }

    /**
     * Contrôles de la clôture mensuelle (E26, D89), rangés par point du référentiel (§11),
     * avec leur état, l'action directe (lien vers l'écran qui corrige) et, pour un contrôle
     * « à vérifier » en défaut, la case « Vérifié » (auteur et date une fois cochée).
     *
     * @return list<array{key: string, topic: string, state: ClosingCheckState, text: string, fix: array{label: string, url: string}|null, reviewable: bool, verified_by: string|null}>
     */
    public function checks(): array
    {
        $period = $this->period();
        $acknowledged = $period === null ? [] : ClosingChecks::acknowledgements($period);

        return array_map(function (ClosingCheck $check) use ($acknowledged): array {
            $ack = $check->needsReview() ? ($acknowledged[$check->key] ?? null) : null;

            return [
                'key' => $check->key,
                'topic' => ClosingChecks::TOPICS[$check->topic] ?? '',
                'state' => $check->state($ack !== null),
                'text' => $check->text(),
                'fix' => $check->passed() ? null : $this->fix($check),
                'reviewable' => $check->needsReview(),
                'verified_by' => $ack === null ? null : 'Vérifié par '.($ack->acknowledger->name ?? '—').' le '.Format::dateTime($ack->acknowledged_at),
            ];
        }, app(ClosingChecks::class)->run($this->exportMonth()));
    }

    /**
     * Coche ou décoche « Vérifié » sur un contrôle « à vérifier » (D89). Le domaine contrôle
     * le droit, l'état de la période et le contrôle.
     */
    public function verify(string $check, bool $verified): void
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            app(AcknowledgeClosingCheck::class)->handle($this->exportMonth()->key(), $check, $verified, $actor);
        } catch (ExportPeriodException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
        }
    }

    /**
     * @return list<array{value: string, label: string, selected: bool}>
     */
    public function journalTabs(): array
    {
        return array_map(fn (AccountingJournal $journal): array => [
            'value' => $journal->value,
            'label' => $journal->label().' ('.ExportOverview::requirement($journal).')',
            'selected' => $journal->value === $this->journal,
        ], AccountingJournal::cases());
    }

    /**
     * @return array{columns: list<array{label: string, numeric: bool}>, rows: list<list<string>>, count: int, total: string|null, total_label: string|null}
     */
    public function preview(): array
    {
        $preview = app(ExportOverview::class)->preview($this->exportMonth(), $this->selectedJournal(), $this->agency);

        return [...$preview, 'total' => $preview['total'] !== null ? Format::money($preview['total']) : null];
    }

    /**
     * Versions déjà générées du journal affiché (agence ou consolidé).
     *
     * @return list<array{id: int, label: string, meta: string, reference: bool}>
     */
    public function files(): array
    {
        return app(ExportOverview::class)->files($this->exportMonth(), $this->selectedJournal(), $this->agency)
            ->map(fn (ExportFile $file): array => [
                'id' => $file->id,
                'label' => $file->format->label().' · version '.$file->version.' · '.$file->rows_count.' ligne'.($file->rows_count > 1 ? 's' : ''),
                'meta' => Format::dateTime($file->generated_at).' · '.($file->generatedBy->name ?? '—'),
                'reference' => $file->is_closing_reference,
            ])->values()->all();
    }

    /**
     * @return list<array{month: string, title: string, meta: string, when: string}>
     */
    public function history(): array
    {
        return array_map(fn (array $row): array => [
            'month' => $row['month']->format('Y-m'),
            'title' => ucfirst((string) $row['month']->locale('fr')->isoFormat('MMMM YYYY')).' · '.$row['journals'].' journa'.($row['journals'] > 1 ? 'ux' : 'l').($row['formats'] !== '' ? ' · '.$row['formats'] : ''),
            'meta' => $row['author'].' · '.match (true) {
                $row['status'] === ExportPeriodStatus::Closed => 'période clôturée le '.Format::date($row['closed_at']),
                $row['reopened'] => 'période rouverte',
                default => mb_strtolower($row['status']->label()),
            },
            'when' => Format::dateTime($row['generated_at']),
        ], app(ExportOverview::class)->history());
    }

    /**
     * @return array<int, string>
     */
    public function agencyOptions(): array
    {
        return Agency::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * Raison pour laquelle le bouton de clôture est désactivé ; null : clôture possible.
     */
    public function closeBlocker(): ?string
    {
        $month = $this->exportMonth();

        return match (true) {
            $month->to->greaterThan(CarbonImmutable::now((string) config('app.timezone'))) => 'Le mois se clôture à partir du '.Format::date($month->to).'.',
            $this->status() === ExportPeriodStatus::Open => 'Générez au moins un journal avant de clôturer.',
            app(ClosingChecks::class)->failures($month) !== [] => 'Corrigez d\'abord les points bloquants signalés ci-dessus.',
            app(ClosingChecks::class)->pendingReviews($month, $this->period()) !== [] => 'Cochez « Vérifié » sur chaque point à vérifier ci-dessus.',
            ! $this->confirmed => 'Cochez la confirmation pour clôturer.',
            default => null,
        };
    }

    /**
     * Génère le journal affiché (ou rend la version identique) puis envoie le lien signé.
     */
    public function download(string $format): void
    {
        /** @var User $actor */
        $actor = auth()->user();
        $format = ExportFormat::tryFrom($format) ?? ExportFormat::Xlsx;

        try {
            $file = app(GenerateJournal::class)->handle($this->exportMonth()->key(), $this->selectedJournal(), $this->agency, $format, $actor);
        } catch (AuthorizationException|InvalidArgumentException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        $this->redirect($this->signedUrl($file), navigate: false);
    }

    public function downloadFile(int $file): void
    {
        $record = ExportFile::query()->find($file);

        if ($record === null || ! (auth()->user()?->can('download', $record) ?? false)) {
            Notification::make()->danger()->title('Fichier introuvable.')->send();

            return;
        }

        $this->redirect($this->signedUrl($record), navigate: false);
    }

    public function close(): void
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            app(ClosePeriod::class)->handle($this->exportMonth()->key(), $this->confirmed, $actor);
        } catch (ExportPeriodException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->persistent()->send();

            return;
        }

        $this->confirmed = false;
        Notification::make()->success()->title('Période '.$this->monthLabel().' clôturée : plus aucune écriture datée du mois (RG-12).')->send();
    }

    public function reopenAction(): Action
    {
        return Action::make('reopen')->label('Rouvrir la période')->color('danger')->outlined()
            ->visible(fn (): bool => ($period = $this->period()) !== null && (auth()->user()?->can('reopen', $period) ?? false))
            ->modalHeading(fn (): string => 'Rouvrir '.$this->monthLabel())
            ->modalDescription('Réouverture exceptionnelle (Q83), journalisée : les écritures du mois sont de nouveau acceptées. Une erreur se corrige d\'ordinaire par un avoir dans la période ouverte.')
            ->schema([
                Textarea::make('reason')->label('Motif')->required()->minLength(ReopenPeriod::MIN_REASON_LENGTH)->maxLength(500)->rows(3),
            ])
            ->action(function (array $data): void {
                /** @var User $actor */
                $actor = auth()->user();

                try {
                    app(ReopenPeriod::class)->handle($this->exportMonth()->key(), (string) $data['reason'], $actor);
                } catch (ExportPeriodException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title('Période '.$this->monthLabel().' rouverte.')->send();
            });
    }

    private function selectedJournal(): AccountingJournal
    {
        return AccountingJournal::tryFrom($this->journal) ?? AccountingJournal::Sales;
    }

    /**
     * Mois valide ; une saisie invalide revient au dernier mois terminé.
     */
    private function exportMonth(): ExportMonth
    {
        $default = CarbonImmutable::now((string) config('app.timezone'))->startOfMonth()->subMonth()->format('Y-m');

        if ($this->month === null || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month) !== 1) {
            $this->month = $default;
        }

        return ExportMonth::of($this->month);
    }

    private function signedUrl(ExportFile $file): string
    {
        return SignedUrls::temporarySignedRoute(
            'filament.admin.private-files.export',
            CarbonImmutable::now()->addMinutes((int) config('aviator.exports.download_link_minutes', 5)),
            ['file' => $file->id],
        );
    }

    /**
     * @return array{label: string, url: string}|null
     */
    private function fix(ClosingCheck $check): ?array
    {
        return match ($check->key) {
            ClosingChecks::DRAFT_INVOICES => count($check->ids) === 1
                ? ['label' => 'Valider la facture', 'url' => InvoiceResource::getUrl('view', ['record' => $check->ids[0]])]
                : ['label' => 'Voir les factures', 'url' => InvoiceResource::getUrl('index')],
            ClosingChecks::OPEN_CASH_SESSIONS => ['label' => 'Voir la caisse', 'url' => CashRegisterPage::getUrl()],
            ClosingChecks::EXPENSES_WITHOUT_MONTH, ClosingChecks::EXPENSES_WITHOUT_DOCUMENT => ['label' => 'Voir les dépenses', 'url' => ExpenseResource::getUrl('index', ['mois' => $this->exportMonth()->key()])],
            ClosingChecks::CASH_DIFFERENCES => ['label' => 'Voir la caisse', 'url' => CashRegisterPage::getUrl()],
            ClosingChecks::UNPAID_INVOICES, ClosingChecks::OVER_ALLOCATION => ['label' => 'Voir les factures', 'url' => InvoiceResource::getUrl('index')],
            ClosingChecks::CONDITIONAL_WITHOUT_JUSTIFICATION => count($check->ids) === 1
                ? ['label' => 'Voir la facture', 'url' => InvoiceResource::getUrl('view', ['record' => $check->ids[0]])]
                : ['label' => 'Voir les factures', 'url' => InvoiceResource::getUrl('index')],
            ClosingChecks::DEPOSITS_TO_REFUND => ['label' => 'Voir les cautions', 'url' => DepositResource::getUrl('index')],
            ClosingChecks::PENDING_REGULARISATIONS => ['label' => 'Voir les approbations', 'url' => ApprovalRequestResource::getUrl('index')],
            default => null,
        };
    }
}
