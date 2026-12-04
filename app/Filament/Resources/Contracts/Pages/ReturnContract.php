<?php

declare(strict_types=1);

namespace App\Filament\Resources\Contracts\Pages;

use App\Domain\Rental\Actions\CloseContract;
use App\Enums\ContractStatus;
use App\Enums\InspectionType;
use App\Filament\Billing\BillingScreens;
use App\Filament\Concerns\DocumentHeading;
use App\Filament\Resources\Contracts\ContractBillingActions;
use App\Filament\Resources\Contracts\ContractResource;
use App\Models\Contract;
use App\Models\ContractCharge;
use App\Models\Deposit;
use App\Models\Inspection;
use App\Models\User;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use App\Support\Ui\StatusPresenter;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Restitution (BO-Restitution) : comparaison départ et retour (D-06), frais figés au retour
 * (D-09, RG-09), caution (F-03 à F-05), puis étapes guidées : facture complémentaire,
 * traitement de la caution, clôture. Le bouton unique de la maquette (« Générer la facture et
 * clôturer », C19) n'est pas reproduit : la facture complémentaire exige le choix des codes
 * fiscaux des frais par l'agent (D54). Toutes les actions sont celles de la fiche du contrat.
 */
class ReturnContract extends Page
{
    use DocumentHeading;
    use InteractsWithRecord;

    protected static string $resource = ContractResource::class;

    protected string $view = 'filament.contracts.return';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(auth()->user()?->can('view', $this->record) ?? false, 403);
    }

    public function contract(): Contract
    {
        /** @var Contract $contract */
        $contract = $this->getRecord();

        return $contract->loadMissing(['customer', 'vehicle.category', 'agency']);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Restitution · '.$this->contract()->number;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $contract = $this->contract();

        return self::headingLine(StatusPresenter::contract($contract), [
            $contract->customer->displayName(),
            $contract->vehicle->label(),
            $contract->returned_at === null ? 'retour non enregistré' : 'retour enregistré le '.Format::dateTime($contract->returned_at),
            $contract->agency->name ?? null,
        ]);
    }

    public function inspection(InspectionType $type): ?Inspection
    {
        return $this->contract()->inspections()->with('damages')->where('type', $type->value)->first();
    }

    /**
     * @return list<ContractCharge>
     */
    public function charges(): array
    {
        return $this->contract()->charges()->orderBy('id')->get()->all();
    }

    public function chargesTotal(): Money
    {
        return array_reduce($this->charges(), fn (Money $sum, ContractCharge $charge): Money => $sum->plus($charge->amount), Money::zero());
    }

    public function deposit(): ?Deposit
    {
        return Deposit::query()->with('paymentMethod')->where('contract_id', $this->contract()->id)->first();
    }

    public function isReturned(): bool
    {
        return in_array($this->contract()->status, [ContractStatus::Returned, ContractStatus::Closed], true);
    }

    protected function getHeaderActions(): array
    {
        $contract = fn (): Contract => $this->contract();
        $reused = array_values(array_filter(
            ContractBillingActions::make(),
            fn (Action $action): bool => in_array($action->getName(), ['supplementaryInvoice', 'refundDeposit', 'requestRetention', 'applyRetention', 'depositReceipt'], true),
        ));

        foreach ($reused as $action) {
            $action->record($contract);
        }

        return [
            Action::make('returnInspection')->label('Voir l’état des lieux de retour')->color('gray')
                ->url(fn (): string => ContractResource::getUrl('inspect', ['record' => $this->contract(), 'type' => 'return'])),
            ...$reused,
            Action::make('close')->label('Clôturer le contrat')
                ->visible(fn (): bool => $this->contract()->status === ContractStatus::Returned && (auth()->user()?->can('update', $this->contract()) ?? false))
                ->requiresConfirmation()
                ->modalDescription('Le contrat clôturé n’est plus modifiable ; une correction passera par un avenant ou une facture complémentaire.')
                ->action(function (): void {
                    BillingScreens::perform(fn (User $actor) => app(CloseContract::class)->handle($this->contract(), $actor), 'Contrat clôturé : il n’est plus modifiable.');
                    $this->record = $this->contract()->refresh();
                }),
        ];
    }
}
