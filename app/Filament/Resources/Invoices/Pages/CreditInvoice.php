<?php

declare(strict_types=1);

namespace App\Filament\Resources\Invoices\Pages;

use App\Domain\Billing\Actions\CreateCreditNote;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Filament\Billing\BillingScreens;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\User;
use App\Support\Money\AmountInput;
use App\Support\Money\Money;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/**
 * Nouvel avoir (BO-Avoir) : lignes de la facture à créditer (totalité, partiel ou non
 * créditée), motif en cartes (pré-remplit le texte, D-08), aperçu et validation. Le crédit,
 * ses plafonds, les taxes aux taux figés et le numéro AV- restent ceux du domaine
 * (CreateCreditNote, E-04, RG-06, RG-07) : l'aperçu n'affiche que la somme HT saisie, les
 * taxes et le TTC sont calculés à la validation (écart C22).
 */
class CreditInvoice extends Page
{
    use InteractsWithRecord;

    /** Motifs proposés (maquette BO-Avoir) ; le texte reste modifiable et obligatoire. */
    public const MOTIVES = [
        'not_performed' => 'Prestation non effectuée',
        'rate_error' => 'Erreur de tarif',
        'goodwill' => 'Geste commercial',
        'early_return' => 'Restitution anticipée (D-08)',
    ];

    protected static string $resource = InvoiceResource::class;

    protected string $view = 'filament.invoices.credit';

    /** @var array<int|string, string> ligne => full | partial | none */
    public array $modes = [];

    /** @var array<int|string, string|null> ligne => montant HT saisi (partiel) */
    public array $partials = [];

    public ?string $motive = null;

    public string $reason = '';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $invoice = $this->invoice();
        abort_unless($invoice->type === InvoiceType::Invoice && $invoice->status === InvoiceStatus::Issued
            && (auth()->user()?->can('creditNote', $invoice) ?? false), 403);

        foreach ($this->lines() as $line) {
            $remaining = $this->remaining($line);
            $this->modes[$line->id] = $remaining->isPositive() ? 'full' : 'none';
            $this->partials[$line->id] = null;
        }
    }

    public function invoice(): Invoice
    {
        /** @var Invoice $invoice */
        $invoice = $this->getRecord();

        return $invoice->loadMissing(['customer', 'contract', 'agency']);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Nouvel avoir';
    }

    public function getSubheading(): string|Htmlable|null
    {
        $invoice = $this->invoice();

        return collect([
            'Sur la facture validée '.$invoice->number,
            $invoice->customer->displayName(),
            $invoice->contract === null ? null : 'contrat '.$invoice->contract->number,
            'l\'avoir reste lié à la facture d\'origine (E-04)',
        ])->filter()->implode(' · ');
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        $invoice = $this->invoice();

        return [
            InvoiceResource::getUrl('index') => 'Factures et avoirs',
            InvoiceResource::getUrl('view', ['record' => $invoice]) => (string) $invoice->number,
            'Nouvel avoir',
        ];
    }

    /**
     * @return list<InvoiceLine>
     */
    public function lines(): array
    {
        return array_values(InvoiceLine::query()->where('invoice_id', $this->invoice()->id)->orderBy('position')->get()->all());
    }

    /** Reste à créditer de la ligne : facturé HT moins les avoirs numérotés déjà liés. */
    public function remaining(InvoiceLine $line): Money
    {
        $notes = Invoice::query()->where('credited_invoice_id', $this->invoice()->id)
            ->where('type', InvoiceType::CreditNote)->whereNotNull('number')->pluck('id');

        $credited = InvoiceLine::query()->whereIn('invoice_id', $notes)
            ->where('source_type', InvoiceLine::SOURCE_INVOICE_LINE)->where('source_id', $line->id)->get()
            ->reduce(fn (Money $sum, InvoiceLine $note): Money => $sum->plus($note->total_excl_tax_amount), Money::zero());

        return $line->total_excl_tax_amount->minus($credited);
    }

    public function chooseMotive(string $key): void
    {
        if (! array_key_exists($key, self::MOTIVES)) {
            return;
        }

        // Le texte n'est remplacé que s'il est vide ou reprend un autre motif proposé.
        if (trim($this->reason) === '' || in_array($this->reason, self::MOTIVES, true)) {
            $this->reason = self::MOTIVES[$key];
        }

        $this->motive = $key;
    }

    /**
     * Montants HT demandés par ligne, d'après la saisie (null : saisie invalide).
     *
     * @return array<int, Money>|null
     */
    public function requested(): ?array
    {
        $amounts = [];

        foreach ($this->lines() as $line) {
            $mode = $this->modes[$line->id] ?? 'none';

            if ($mode === 'full') {
                $amounts[$line->id] = $this->remaining($line);
            } elseif ($mode === 'partial') {
                try {
                    $amount = AmountInput::parse($this->partials[$line->id] ?? null);
                } catch (InvalidArgumentException) {
                    return null;
                }

                if ($amount !== null && $amount->isPositive()) {
                    $amounts[$line->id] = $amount;
                }
            }
        }

        return $amounts;
    }

    public function creditedTotal(): ?Money
    {
        $requested = $this->requested();

        return $requested === null ? null : array_reduce($requested, fn (Money $sum, Money $amount): Money => $sum->plus($amount), Money::zero());
    }

    /** Raison qui empêche la validation, ou null. */
    public function blocker(): ?string
    {
        $requested = $this->requested();

        return match (true) {
            $requested === null => 'Montant partiel invalide : chiffres, virgule décimale, 3 décimales au plus.',
            $requested === [] => 'Choisissez au moins une ligne à créditer.',
            $this->motive === null => 'Choisissez un motif.',
            mb_strlen(trim($this->reason)) < CreateCreditNote::MIN_REASON_LENGTH => 'Précisez le motif ('.CreateCreditNote::MIN_REASON_LENGTH.' caractères au moins).',
            default => null,
        };
    }

    public function validateAction(): Action
    {
        return Action::make('validate')->label('Valider l’avoir')
            ->disabled(fn (): bool => $this->blocker() !== null)
            ->requiresConfirmation()
            ->modalHeading('Valider l’avoir ?')
            ->modalDescription('Le numéro définitif sera attribué à la validation, dans la série AV-, sans trou (RG-07). L’avoir sera verrouillé comme la facture ; la facture d’origine n’est pas modifiée.')
            ->modalSubmitActionLabel('Valider l’avoir')
            ->action(function (): void {
                $amounts = array_map(fn (Money $amount): string => $amount->toDecimalString(), $this->requested() ?? []);
                $note = BillingScreens::run(fn (User $actor): Invoice => app(CreateCreditNote::class)->handle($this->invoice(), $amounts, $this->reason, $actor));

                Notification::make()->success()
                    ->title('Avoir '.$note->number.' validé.')
                    ->body('Numéro attribué à la validation, sans trou (RG-07). Il est verrouillé comme la facture.')
                    ->send();

                $this->redirect(InvoiceResource::getUrl('view', ['record' => $note]));
            });
    }
}
