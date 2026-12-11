<?php

declare(strict_types=1);

namespace App\Filament\Pages\Settings;

use App\Domain\Billing\Exceptions\NumberingException;
use App\Domain\Billing\Numbering\ChangeSeriesFormat;
use App\Filament\Clusters\SettingsCluster;
use App\Models\FiscalReference;
use App\Models\SequenceSeries;
use App\Models\SequenceSeriesChange;
use App\Models\User;
use App\Support\Authorization\Permission;
use App\Support\Sequences\SequencePeriod;
use App\Support\Sequences\Series;
use App\Support\Sequences\SeriesFormat;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use InvalidArgumentException;

/**
 * Numérotation des factures (A-07, D90) : préfixe et modèle des séries factures et avoirs,
 * aperçu du prochain numéro, compteurs en lecture seule. Super admin seul. Les contrôles
 * sont ceux de la commande aviator:numbering : un seul service, ChangeSeriesFormat.
 *
 * Le format avec l'année et la remise à zéro annuelle restent grisés tant qu'aucune version
 * du référentiel fiscal postérieure à la v1.0 (confirmation écrite du cabinet, CLAUDE.md
 * règle 3) n'est enregistrée ou choisie.
 */
class NumberingSettingsPage extends Page
{
    /** Séries réglées à l'écran (D90) ; les reçus de caution restent à la commande. */
    public const SERIES = [Series::Invoice, Series::CreditNote];

    /** Modèles proposés ; le modèle en vigueur s'y ajoute s'il n'y figure pas. */
    public const TEMPLATES = [
        '{PREFIX}-{SEQUENCE}',
        '{PREFIX}/{SEQUENCE}',
        '{PREFIX}{SEQUENCE}',
        '{PREFIX}-{YEAR}-{SEQUENCE}',
        '{PREFIX}/{YEAR}/{SEQUENCE}',
        '{PREFIX}{YEAR}{SEQUENCE}',
    ];

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $navigationLabel = 'Numérotation des factures';

    protected static ?int $navigationSort = 11;

    protected static ?string $slug = 'reglages/numerotation-des-factures';

    protected static ?string $title = 'Numérotation des factures';

    protected string $view = 'filament.pages.settings.numbering';

    /**
     * Saisie par série : prefix, template, padding, yearly_reset, confirmation, decided_by.
     *
     * @var array<string, array<string, mixed>>
     */
    public array $forms = [];

    /**
     * Référence du module A dans la navigation des sections (BO-Parametres).
     */
    public static function getNavigationBadge(): ?string
    {
        return 'A-07';
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'gray';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::FiscalManage->value) ?? false;
    }

    public function mount(): void
    {
        foreach (self::SERIES as $series) {
            $this->fillForm($series);
        }
    }

    /**
     * État de chaque série, calculé par le service : format en vigueur, compteur, aperçu du
     * prochain numéro avec la saisie, verrous, derniers changements.
     *
     * @return list<array<string, mixed>>
     */
    public function series(): array
    {
        $service = app(ChangeSeriesFormat::class);
        $now = CarbonImmutable::now();

        return array_map(function (Series $series) use ($service, $now): array {
            $config = SequenceSeries::ensure($series);
            $current = $config->format();
            $proposed = $this->proposedFormat($series);

            return [
                'key' => $series->value,
                'label' => $series->label(),
                'current' => $current->template,
                'counter' => $service->lastValue($series, $current, $now),
                'next' => $service->preview($series, $current, $now),
                'proposed' => $proposed instanceof SeriesFormat ? $service->preview($series, $proposed, $now) : null,
                'invalid' => is_string($proposed) ? $proposed : null,
                'year_format' => $config->yearFormatReference?->label(),
                'yearly_reset' => $config->yearlyResetReference?->label(),
                'reset_available' => $config->yearly_reset_reference_id !== null || $this->hasConfirmation($series),
                'history' => $config->changes()->latest('id')->limit(5)->get()->map(fn (SequenceSeriesChange $change): array => [
                    'at' => $change->created_at->timezone('Africa/Tunis')->format('d/m/Y H:i'),
                    'before' => $change->before['example'],
                    'after' => $change->after['example'],
                    'by' => $change->decided_by,
                ])->all(),
            ];
        }, self::SERIES);
    }

    /**
     * Modèles proposés pour la série ; ceux avec l'année sont grisés tant que le verrou
     * D27-2 est fermé et qu'aucune confirmation n'est choisie.
     *
     * @return list<array{value: string, disabled: bool}>
     */
    public function templateOptions(string $series): array
    {
        $case = $this->seriesOrFail($series);
        $config = SequenceSeries::ensure($case);
        $templates = array_values(array_unique([...self::TEMPLATES, $config->template]));
        $yearOpen = $config->year_format_reference_id !== null || $this->hasConfirmation($case);

        return array_map(fn (string $template): array => [
            'value' => $template,
            'disabled' => str_contains($template, '{YEAR}') && ! $yearOpen,
        ], $templates);
    }

    /**
     * Versions du référentiel fiscal postérieures à la v1.0 : seules à pouvoir ouvrir le
     * format avec l'année ou la remise à zéro annuelle.
     *
     * @return array<string, string>
     */
    public function confirmationOptions(): array
    {
        $baseline = FiscalReference::query()->where('version', ChangeSeriesFormat::BASELINE_REFERENCE_VERSION)->first();

        if ($baseline === null) {
            return [];
        }

        return FiscalReference::query()
            ->where('validated_at', '>', $baseline->validated_at)
            ->orderBy('validated_at')
            ->get()
            ->mapWithKeys(fn (FiscalReference $reference): array => [$reference->version => $reference->label()])
            ->all();
    }

    public function save(string $series): void
    {
        abort_unless(static::canAccess(), 403);

        $case = $this->seriesOrFail($series);
        $form = $this->forms[$series] ?? [];
        /** @var User $actor */
        $actor = auth()->user();
        $this->resetErrorBag("forms.{$series}");

        try {
            $change = app(ChangeSeriesFormat::class)->handle(
                $case,
                $this->text($form['prefix'] ?? null),
                $this->text($form['template'] ?? null),
                is_numeric($form['padding'] ?? null) ? (int) $form['padding'] : null,
                ($form['yearly_reset'] ?? false) === true ? SequencePeriod::Year : SequencePeriod::None,
                (string) ($form['decided_by'] ?? ''),
                $this->text($form['confirmation'] ?? null),
                $actor->name,
                request()->ip(),
                actor: $actor,
                via: 'screen',
            );
        } catch (NumberingException $exception) {
            $this->addError("forms.{$series}", $exception->getMessage());

            return;
        }

        if ($change === null) {
            Notification::make()->info()->title('Aucun changement : la série a déjà ce format.')->send();

            return;
        }

        $this->fillForm($case);
        $next = app(ChangeSeriesFormat::class)->preview($case, SequenceSeries::ensure($case)->format());
        Notification::make()->success()
            ->title('Modifications enregistrées et inscrites au journal d’audit.')
            ->body("Prochain numéro : {$next}. Les numéros déjà attribués ne changent pas.")
            ->send();
    }

    private function fillForm(Series $series): void
    {
        $format = SequenceSeries::ensure($series)->format();

        $this->forms[$series->value] = [
            'prefix' => $format->prefix,
            'template' => $format->template,
            'padding' => $format->padding,
            'yearly_reset' => $format->resetsYearly(),
            'confirmation' => '',
            'decided_by' => '',
        ];
    }

    /**
     * Format saisi, ou le motif de refus du modèle (affiché sous l'aperçu).
     */
    private function proposedFormat(Series $series): SeriesFormat|string
    {
        $form = $this->forms[$series->value] ?? [];

        try {
            return new SeriesFormat(
                (string) ($form['prefix'] ?? ''),
                (string) ($form['template'] ?? ''),
                is_numeric($form['padding'] ?? null) ? (int) $form['padding'] : 0,
                ($form['yearly_reset'] ?? false) === true ? SequencePeriod::Year : SequencePeriod::None,
            );
        } catch (InvalidArgumentException $exception) {
            return $exception->getMessage();
        }
    }

    private function hasConfirmation(Series $series): bool
    {
        $chosen = $this->text($this->forms[$series->value]['confirmation'] ?? null);

        return $chosen !== null && array_key_exists($chosen, $this->confirmationOptions());
    }

    private function seriesOrFail(string $series): Series
    {
        $case = Series::tryFrom($series);
        abort_unless(in_array($case, self::SERIES, true), 404);

        return $case;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
