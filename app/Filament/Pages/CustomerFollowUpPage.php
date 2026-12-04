<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Crm\Actions\UpdateComplaint;
use App\Domain\Crm\ComplaintAssignees;
use App\Domain\Crm\ComplaintBoard;
use App\Domain\Crm\CustomerRecordAccess;
use App\Domain\Crm\Exceptions\CrmException;
use App\Enums\ComplaintStatus;
use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Complaint;
use App\Models\User;
use App\Policies\ComplaintPolicy;
use App\Support\Authorization\Permission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * « Suivi clients » (BO-CRM, K-14 à K-18). Lot L8 : bloc « Réclamations (K-15) » pour les
 * 3 profils, dans la portée de chacun (RG-13) ; traitement par UpdateComplaint. Segments
 * (K-16) et rappels de suivi (K-17) au lot L9 ; meilleurs clients et répartition (I-18,
 * I-19) avec les statistiques.
 */
class CustomerFollowUpPage extends Page
{
    protected string $view = 'filament.pages.customer-follow-up';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $navigationLabel = 'Suivi clients';

    protected static ?string $title = 'Suivi clients';

    protected static ?string $slug = 'suivi-clients';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(ComplaintPolicy::class)->viewAny($user);
    }

    public function getSubheading(): string
    {
        return $this->actor()->canActOnAllAgencies()
            ? 'Réclamations des 4 agences · jamais visibles par le client'
            : 'Réclamations de vos agences (RG-13) · jamais visibles par le client';
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        return ['Clients', 'Suivi clients'];
    }

    public function board(): ComplaintBoard
    {
        return app(ComplaintBoard::class);
    }

    /** Lien vers la fiche, seulement si l'utilisateur peut l'ouvrir (D60). */
    public function customerUrl(Complaint $complaint): ?string
    {
        $customer = $complaint->customer;

        return $customer !== null && app(CustomerRecordAccess::class)->canOpen($this->actor(), $customer)
            ? CustomerResource::getUrl('view', ['record' => $customer])
            : null;
    }

    public function canHandle(Complaint $complaint): bool
    {
        return app(ComplaintPolicy::class)->update($this->actor(), $complaint);
    }

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('addressBook')->label('Ouvrir le carnet d\'adresses')->color('gray')
                ->url(fn (): string => CustomerResource::getUrl())
                ->visible(fn (): bool => $this->actor()->checkPermissionTo(Permission::CustomersAddressBook->value)),
        ];
    }

    /**
     * « Traiter » : statut, responsable, échéance ; « Traitée » exige la suite donnée.
     */
    public function handleAction(): Action
    {
        return Action::make('handle')->label('Traiter')->link()->size('sm')
            ->modalHeading(fn (array $arguments): string => 'Réclamation · '.($this->complaint($arguments)->customer?->displayName() ?? ''))
            ->modalDescription(fn (array $arguments): string => $this->complaint($arguments)->subject.' — '.$this->complaint($arguments)->body)
            ->modalSubmitActionLabel('Enregistrer')
            ->fillForm(fn (array $arguments): array => [
                'status' => $this->complaint($arguments)->status->value,
                'assigned_to' => $this->complaint($arguments)->assigned_to,
                'due_on' => $this->complaint($arguments)->due_on?->toDateString(),
            ])
            ->schema(fn (array $arguments): array => [
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('status')->label('Statut')->required()->live()->selectablePlaceholder(false)
                        ->options(collect(ComplaintStatus::cases())->mapWithKeys(fn (ComplaintStatus $status): array => [$status->value => $status->label()])->all()),
                    Select::make('assigned_to')->label('Responsable')->placeholder('À désigner')
                        ->options(app(ComplaintAssignees::class)->options($this->complaint($arguments)->agency_id)),
                    DatePicker::make('due_on')->label('Échéance'),
                ]),
                Textarea::make('resolution')->label('Suite donnée')->rows(3)
                    ->required(fn (Get $get): bool => $get('status') === ComplaintStatus::Resolved->value && $this->complaint($arguments)->status !== ComplaintStatus::Resolved)
                    ->minLength(UpdateComplaint::MIN_RESOLUTION)
                    ->helperText('Inscrite au journal des interactions du client (K-14). Des faits seulement.')
                    ->visible(fn (Get $get): bool => $get('status') === ComplaintStatus::Resolved->value),
            ])
            ->action(function (array $data, array $arguments, Action $action): void {
                try {
                    app(UpdateComplaint::class)->handle($this->complaint($arguments), $data, $this->actor());
                } catch (CrmException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();

                    return;
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(collect($exception->errors())->flatten()->first() ?? 'Saisie invalide.')->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()->title('Réclamation mise à jour.')->send();
            });
    }

    /**
     * Réclamation dans la portée de l'utilisateur (AgencyScope) ; 404 sinon.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function complaint(array $arguments): Complaint
    {
        return Complaint::query()->with('customer')->findOrFail((int) ($arguments['complaint'] ?? 0));
    }

    private function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
