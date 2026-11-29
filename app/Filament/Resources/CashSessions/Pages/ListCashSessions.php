<?php

namespace App\Filament\Resources\CashSessions\Pages;

use App\Domain\Billing\Cash\CashRegister;
use App\Filament\Billing\BillingScreens;
use App\Filament\Forms\AmountField;
use App\Filament\Resources\CashSessions\CashSessionResource;
use App\Models\Agency;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

/**
 * Caisses des agences de l'utilisateur (E-09, Q55) : ouverture du jour avec le fond de
 * caisse ; la clôture se fait depuis la ligne de la caisse ouverte.
 */
class ListCashSessions extends ListRecords
{
    protected static string $resource = CashSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')->label('Ouvrir la caisse du jour')->icon(Heroicon::OutlinedLockOpen)->color('success')
                ->schema([
                    Select::make('agency_id')->label('Agence')->required()
                        ->options(fn (): array => $this->agencies())
                        ->default(fn (): ?int => count($this->agencies()) === 1 ? (int) array_key_first($this->agencies()) : null),
                    AmountField::make('opening_amount')->label('Fond de caisse')->required()->default('0'),
                ])
                ->modalDescription('Une seule caisse par agence et par jour, après la clôture de la précédente. Les espèces du jour s\'y rattachent.')
                ->action(function (array $data): void {
                    BillingScreens::perform(
                        fn (User $actor) => app(CashRegister::class)->open(Agency::query()->findOrFail((int) $data['agency_id']), $data['opening_amount'], $actor),
                        'Caisse ouverte.',
                    );
                }),
        ];
    }

    /**
     * Agences où l'utilisateur agit.
     *
     * @return array<int, string>
     */
    private function agencies(): array
    {
        /** @var User $actor */
        $actor = auth()->user();

        return Agency::query()->orderBy('name')->get()
            ->filter(fn (Agency $agency): bool => $actor->canActOnAgency($agency->id))
            ->pluck('name', 'id')->all();
    }
}
