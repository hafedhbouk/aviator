<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Billing\Cash\CashRegister;
use App\Filament\Billing\BillingScreens;
use App\Filament\Forms\AmountField;
use App\Filament\Pages\Cash\CashDayBoard;
use App\Filament\Resources\CashSessions\CashSessionResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Models\Agency;
use App\Models\CashSession;
use App\Models\User;
use App\Support\Agency\CurrentAgency;
use App\Support\Ui\AgencyColor;
use App\Support\Ui\Format;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;

/**
 * Caisse du jour d'une agence (BO-Caisse, E-06, E-09, F-07) : encaissements par mode,
 * encaissements du jour, mouvements de cautions, clôture des espèces. Ouverture et clôture
 * par CashRegister (aucune nouvelle règle) ; caisse clôturée en lecture seule.
 * L'utilisateur d'agence voit sa caisse ; le super admin et l'admin choisissent l'agence.
 */
class CashRegisterPage extends Page
{
    protected string $view = 'filament.pages.cash-register';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Encaissements et caisse';

    protected static ?string $slug = 'facturation/caisse-du-jour';

    #[Url]
    public ?int $agency = null;

    #[Url]
    public ?string $date = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', CashSession::class) ?? false;
    }

    public function mount(): void
    {
        $user = $this->user();
        $choices = $this->agencyChoices();

        if ($this->agency === null || ! array_key_exists($this->agency, $choices)) {
            $current = app(CurrentAgency::class)->id($user);
            $this->agency = $current !== null && array_key_exists($current, $choices) ? $current : (int) array_key_first($choices);
        }
    }

    public function day(): CarbonImmutable
    {
        $timezone = (string) config('app.timezone');

        try {
            return $this->date !== null ? CarbonImmutable::createFromFormat('Y-m-d', $this->date, $timezone)->startOfDay() : CarbonImmutable::now($timezone)->startOfDay();
        } catch (\Throwable) {
            return CarbonImmutable::now($timezone)->startOfDay();
        }
    }

    public function board(): CashDayBoard
    {
        return new CashDayBoard((int) $this->agency, $this->day());
    }

    public function getTitle(): string|Htmlable
    {
        return 'Caisse du '.$this->day()->locale('fr')->isoFormat('dddd').' '.Format::date($this->day());
    }

    public function getSubheading(): string|Htmlable|null
    {
        $session = $this->board()->session();
        $agency = Agency::query()->find($this->agency);
        $parts = ['Agence de '.($agency->name ?? '—')];

        if ($session !== null) {
            $parts[] = 'ouverte à '.Format::time($session->opened_at);
            $parts[] = 'fonds de caisse '.$session->opening_amount->format().' (E-09)';
        }

        return implode(' · ', $parts);
    }

    /**
     * Agences dont l'utilisateur voit la caisse.
     *
     * @return array<int, string>
     */
    public function agencyChoices(): array
    {
        $user = $this->user();

        return Agency::query()->orderBy('name')->get()
            ->filter(fn (Agency $agency): bool => $user->canActOnAgency($agency->id))
            ->pluck('name', 'id')->all();
    }

    /**
     * @return list<array{id: int, name: string, dot: string}>
     */
    public function agencyPills(): array
    {
        $choices = $this->agencyChoices();

        return count($choices) < 2 ? [] : Agency::query()->whereIn('id', array_keys($choices))->orderBy('name')->get(['id', 'code', 'name'])
            ->map(fn (Agency $agency): array => ['id' => $agency->id, 'name' => $agency->name, 'dot' => AgencyColor::dotClass($agency->code)])
            ->values()->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('previousDay')->label(fn (): string => '‹ '.$this->day()->subDay()->format('d/m'))->color('gray')
                ->url(fn (): string => self::getUrl(['agency' => $this->agency, 'date' => $this->day()->subDay()->format('Y-m-d')])),
            Action::make('journal')->label('Journal de caisse')->color('gray')
                ->url(fn (): string => CashSessionResource::getUrl())
                ->visible(fn (): bool => CashSessionResource::canAccess()),
            Action::make('collect')->label('+ Encaissement')
                ->url(fn (): string => InvoiceResource::getUrl('index', ['filters' => ['unpaid' => ['isActive' => true]]]))
                ->visible(fn (): bool => InvoiceResource::canAccess() && $this->isToday()),
            Action::make('open')->label('Ouvrir la caisse du jour')->icon(Heroicon::OutlinedLockOpen)
                ->visible(fn (): bool => $this->isToday() && $this->board()->session() === null
                    && $this->user()->can('open', [CashSession::class, $this->agency]))
                ->schema([AmountField::make('opening_amount')->label('Fond de caisse')->required()->default('0')])
                ->modalDescription('Une seule caisse par agence et par jour, après la clôture de la précédente.')
                ->action(function (array $data): void {
                    BillingScreens::perform(
                        fn (User $actor) => app(CashRegister::class)->open(Agency::query()->findOrFail((int) $this->agency), $data['opening_amount'], $actor),
                        'Caisse ouverte.',
                    );
                }),
            Action::make('close')->label('Clôturer la caisse du jour')->icon(Heroicon::OutlinedLockClosed)
                ->visible(fn (): bool => ($session = $this->board()->session()) !== null && $session->isOpen() && $this->user()->can('close', $session))
                ->schema([
                    AmountField::make('counted_amount')->label('Espèces comptées')->required()
                        ->default(fn (): ?string => ($session = $this->board()->session()) === null ? null : CashRegister::expected($session)->toDecimalString()),
                    Textarea::make('difference_reason')->label('Motif de l’écart (obligatoire s’il y en a un)')->maxLength(500),
                ])
                ->modalDescription(fn (): string => 'Espèces attendues : '.(($session = $this->board()->session()) === null ? '—' : CashRegister::expected($session)->format())
                    .'. L’écart éventuel est indiqué sur le journal de caisse et visible du siège. Clôturée, la caisse ne change plus.')
                ->action(function (array $data): void {
                    $session = $this->board()->session();
                    if ($session !== null) {
                        BillingScreens::perform(fn (User $actor) => app(CashRegister::class)->close($session, $data['counted_amount'], $data['difference_reason'] ?? null, $actor), 'Caisse clôturée.');
                    }
                }),
        ];
    }

    public function isToday(): bool
    {
        return $this->day()->isSameDay(CarbonImmutable::now((string) config('app.timezone')));
    }

    public function paymentsUrl(): ?string
    {
        return PaymentResource::canAccess() ? PaymentResource::getUrl() : null;
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
