<?php

declare(strict_types=1);

namespace App\Filament\Resources\Fines\Pages;

use App\Domain\Fines\Actions\DecideFine;
use App\Domain\Fines\FineLookup;
use App\Domain\Fines\FineProgress;
use App\Enums\FineMatchState;
use App\Enums\FineStatus;
use App\Filament\Concerns\DocumentHeading;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Fines\FineResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceScreens;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Contract;
use App\Models\Driver;
use App\Models\Fine;
use App\Models\User;
use App\Settings\FleetSettings;
use App\Support\Ui\Format;
use App\Support\Ui\Progress;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Fiche d'une amende (lot E6) : l'avis, « Qui conduisait ? » (contrat, client, conducteurs
 * autorisés, ou candidats à vérifier, ou hors location), la suite et l'échéance. Actions du
 * siège selon FinePolicy : rattacher le contrat, décider, noter le paiement. Refacturation
 * absente (Q135) ; désignation enregistrée sans document (Q134).
 */
class ViewFine extends ViewRecord
{
    use DocumentHeading;

    protected static string $resource = FineResource::class;

    protected string $view = 'filament.fines.view-fine';

    protected function fillForm(): void {}

    public function fine(): Fine
    {
        /** @var Fine $fine */
        $fine = $this->getRecord();

        return $fine->loadMissing(['vehicle', 'agency', 'contract.agency', 'decider']);
    }

    /**
     * Frise d'étapes de l'amende (complément « Évolutions du parc », lot C1), lue par FineProgress.
     */
    public function progress(): Progress
    {
        return app(FineProgress::class)->for($this->fine());
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [VehicleResource::getUrl() => 'Parc', FineResource::getUrl() => 'Amendes', $this->fine()->number];
    }

    public function getTitle(): string|Htmlable
    {
        return 'Amende '.$this->fine()->number;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $fine = $this->fine();

        return self::headingLine($fine->status, [
            'Avis n° '.$fine->notice_number,
            'agence de '.($fine->agency->name ?? '—'),
        ]);
    }

    public function fileUrl(): ?string
    {
        $fine = $this->fine();

        return $fine->file_path === null ? null : route('filament.admin.private-files.fine', ['fine' => $fine->id]);
    }

    public function contractUrl(Contract $contract): string
    {
        return ContractResource::getUrl('view', ['record' => $contract]);
    }

    /**
     * Client et conducteurs autorisés du contrat retenu (portée de l'utilisateur).
     *
     * @return array{customer: string, drivers: list<array{name: string, role: string, license: string}>}|null
     */
    public function driving(): ?array
    {
        $contract = $this->fine()->contract;

        if ($contract === null) {
            return null;
        }

        $drivers = $contract->drivers()->get()
            ->sortByDesc(fn (Driver $driver): bool => (bool) $driver->getRelationValue('pivot')?->getAttribute('is_primary'))
            ->map(fn (Driver $driver): array => [
                'name' => trim($driver->first_name.' '.$driver->last_name),
                'role' => (bool) $driver->getRelationValue('pivot')?->getAttribute('is_primary') ? 'Conducteur principal' : 'Conducteur additionnel',
                'license' => $driver->license_expires_on !== null ? 'permis valable jusqu’au '.Format::date($driver->license_expires_on) : 'permis sans date de fin',
            ])->values()->all();

        return ['customer' => $contract->customer?->displayName() ?? '—', 'drivers' => $drivers];
    }

    /**
     * Contrats proches de l'infraction, à vérifier (recalculés avec la marge actuelle) ;
     * seulement ceux que l'utilisateur peut ouvrir (ContractPolicy, RG-13, lot E9).
     *
     * @return list<Contract>
     */
    public function candidates(): array
    {
        $fine = $this->fine();
        $user = auth()->user();

        if ($fine->match_state !== FineMatchState::ToCheck || ! $user instanceof User) {
            return [];
        }

        return array_values(array_filter(
            app(FineLookup::class)->find($fine->vehicle, $fine->offence_at)->candidates,
            fn (Contract $contract): bool => $user->can('view', $contract),
        ));
    }

    public function contractPeriod(Contract $contract): string
    {
        return Format::dateTime($contract->departed_at).' → '.($contract->returned_at !== null ? Format::dateTime($contract->returned_at) : 'en cours');
    }

    /**
     * Échéance de paiement : jours restants tant que l'amende est à régler.
     *
     * @return array{late: bool, soon: bool, text: string}|null
     */
    public function due(): ?array
    {
        $fine = $this->fine();

        if (! $fine->status->awaitsPayment()) {
            return null;
        }

        $today = CarbonImmutable::today((string) config('app.timezone'));
        $days = (int) $today->diffInDays($fine->due_on, false);

        return [
            'late' => $days < 0,
            'soon' => $days <= app(FleetSettings::class)->fines_alert_days,
            'text' => $days < 0 ? 'Échéance dépassée depuis '.abs($days).' jour(s) ('.Format::date($fine->due_on).')' : 'Échéance de paiement dans '.$days.' jour(s) ('.Format::date($fine->due_on).')',
        ];
    }

    protected function getHeaderActions(): array
    {
        $actor = fn (): User => auth()->user() ?? abort(403);

        return [
            Action::make('assignContract')->label('Rattacher le contrat')->color('gray')
                ->visible(fn (Fine $record): bool => in_array($record->status, [FineStatus::Pending, FineStatus::Contested], true) && $actor()->can('update', $record))
                ->schema([
                    Select::make('contract_id')->label('Contrat en cours au moment de l’infraction')
                        ->options(fn (Fine $record): array => ['none' => 'Hors location (à la charge de l’agence qui détenait le véhicule)']
                            + collect(app(FineLookup::class)->find($record->vehicle, $record->offence_at)->candidates)
                                ->mapWithKeys(fn (Contract $contract): array => [(string) $contract->id => $contract->number.' · '.$this->contractPeriod($contract)])->all())
                        ->required(),
                ])
                ->action(function (Fine $record, array $data) use ($actor): void {
                    $id = ($data['contract_id'] ?? 'none') === 'none' ? null : (int) $data['contract_id'];
                    MaintenanceScreens::run(fn () => app(DecideFine::class)->assignContract($record, $id, $actor()));
                    Notification::make()->success()->title('Contrat de l’amende enregistré.')->send();
                }),
            Action::make('decide')->label('Décider de la suite')
                ->visible(fn (Fine $record): bool => $record->status->decisions() !== [] && $actor()->can('update', $record))
                ->modalDescription('La refacturation au client n’est pas proposée : clause du contrat et traitement fiscal à valider. La désignation est enregistrée sans document, en attendant la procédure du conseil juridique.')
                ->schema([
                    Select::make('status')->label('Décision')->required()
                        ->options(fn (Fine $record): array => collect($record->status->decisions())
                            ->filter(fn (FineStatus $to): bool => $to !== FineStatus::DriverDesignated || $record->contract_id !== null)
                            ->mapWithKeys(fn (FineStatus $to): array => [$to->value => $to->label()])->all()),
                    Textarea::make('note')->label('Précision')->maxLength(DecideFine::MAX_NOTE_LENGTH)->rows(2),
                ])
                ->action(function (Fine $record, array $data) use ($actor): void {
                    MaintenanceScreens::run(fn () => app(DecideFine::class)->decide($record, $data, $actor()));
                    Notification::make()->success()->title('Décision enregistrée.')->send();
                }),
            Action::make('markPaid')->label('Noter le paiement')
                ->visible(fn (Fine $record): bool => $record->status === FineStatus::ChargedToAviator && $actor()->can('update', $record))
                ->fillForm(fn (): array => ['paid_on' => CarbonImmutable::today((string) config('app.timezone'))->toDateString()])
                ->schema([DatePicker::make('paid_on')->label('Payée le')->required()->maxDate(now())])
                ->action(function (Fine $record, array $data) use ($actor): void {
                    MaintenanceScreens::run(fn () => app(DecideFine::class)->markPaid($record, (string) $data['paid_on'], $actor()));
                    Notification::make()->success()->title('Paiement enregistré.')->send();
                }),
        ];
    }
}
