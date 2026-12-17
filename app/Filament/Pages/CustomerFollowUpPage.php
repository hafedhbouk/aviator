<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Crm\AccountErasure;
use App\Domain\Crm\Actions\HandleSiteMessage;
use App\Domain\Crm\Actions\ReplyToCustomerMessage;
use App\Domain\Crm\Actions\ScheduleFollowUp;
use App\Domain\Crm\Actions\UpdateComplaint;
use App\Domain\Crm\ComplaintAssignees;
use App\Domain\Crm\ComplaintBoard;
use App\Domain\Crm\CustomerMessageBoard;
use App\Domain\Crm\CustomerRecordAccess;
use App\Domain\Crm\CustomerSegments;
use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Crm\FollowUpBoard;
use App\Domain\Crm\ReviewBoard;
use App\Domain\Crm\SiteMessageBoard;
use App\Enums\ComplaintStatus;
use App\Enums\CustomerSegment;
use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Complaint;
use App\Models\CustomerFollowUp;
use App\Models\CustomerMessage;
use App\Models\SiteMessage;
use App\Models\User;
use App\Policies\ComplaintPolicy;
use App\Support\Authorization\Permission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * « Suivi clients » (BO-CRM, K-14 à K-18) : segments (K-16, super admin seul, D15, D64),
 * réclamations (K-15) dans la portée de chacun (RG-13), rappels de suivi (K-17) de
 * l'utilisateur. Règles : CustomerSegments, ComplaintBoard, UpdateComplaint, FollowUpBoard,
 * ScheduleFollowUp ; messages de l'espace client (L-18) : CustomerMessageBoard,
 * ReplyToCustomerMessage ; messages des visiteurs du site public (D128) : SiteMessageBoard,
 * HandleSiteMessage. Notifications groupées (K-18) : lot 2 ; tuiles d'indicateurs, meilleurs
 * clients et répartition (I-18, I-19) : statistiques (phase 9).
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
            ? 'Réclamations des 4 agences et rappels de suivi · jamais visibles par le client'
            : 'Réclamations de vos agences (RG-13) et vos rappels de suivi · jamais visibles par le client';
    }

    public function showsSegments(): bool
    {
        return CustomerSegments::allowed($this->actor());
    }

    /**
     * Segments et effectifs (D64), super admin seul (D15) : rien n'est calculé pour les autres.
     *
     * @return list<array{segment: CustomerSegment, count: int, description: string, url: string}>
     */
    public function segments(): array
    {
        if (! $this->showsSegments()) {
            return [];
        }

        $segments = app(CustomerSegments::class);
        $counts = $segments->counts();

        return array_map(fn (CustomerSegment $segment): array => [
            'segment' => $segment,
            'count' => $counts[$segment->value],
            'description' => $segments->description($segment),
            'url' => $this->segmentUrl($segment),
        ], CustomerSegment::cases());
    }

    public function segmentUrl(CustomerSegment $segment): string
    {
        return CustomerResource::getUrl('index', ['filters' => ['segment' => ['value' => $segment->value]]]);
    }

    public function followUps(): FollowUpBoard
    {
        return app(FollowUpBoard::class);
    }

    /**
     * Coche ou décoche un rappel (responsable, auteur ou super admin).
     */
    public function toggleFollowUp(int $followUpId): void
    {
        $followUp = CustomerFollowUp::query()->findOrFail($followUpId);

        try {
            app(FollowUpBoard::class)->toggle($followUp, ! $followUp->isDone(), $this->actor());
        } catch (CrmException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
        }
    }

    public function user(): User
    {
        return $this->actor();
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

    public function messageBoard(): CustomerMessageBoard
    {
        return app(CustomerMessageBoard::class);
    }

    public function siteMessageBoard(): SiteMessageBoard
    {
        return app(SiteMessageBoard::class);
    }

    /**
     * « Marquer traité » un message de visiteur (D128), dans la portée de l'utilisateur ; 404 sinon.
     */
    public function handleSiteMessage(int $messageId): void
    {
        try {
            app(HandleSiteMessage::class)->handle(SiteMessage::query()->findOrFail($messageId), $this->actor());
        } catch (CrmException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title('Message traité.')->send();
    }

    public function canReply(CustomerMessage $message): bool
    {
        return app(ReplyToCustomerMessage::class)->canReply($this->actor(), $message);
    }

    /** Lien vers la fiche, seulement si l'utilisateur peut l'ouvrir (D60). */
    public function customerUrl(Complaint|CustomerMessage $record): ?string
    {
        $customer = $record->customer;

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
            $this->segmentFollowUpAction(),
            Action::make('reviews')->label('Avis clients')->color('gray')
                ->url(fn (): string => ReviewsPage::getUrl())
                ->visible(fn (): bool => ReviewBoard::allowed($this->actor())),
            // Demandes de suppression de compte (L-05, D119, lot L17) : super admin, nombre en attente.
            Action::make('accountDeletions')->label(fn (): string => 'Suppressions de compte ('.app(AccountErasure::class)->count().')')->color('gray')
                ->url(fn (): string => AccountDeletionsPage::getUrl())
                ->visible(fn (): bool => AccountErasure::allowed($this->actor())),
            Action::make('addressBook')->label('Ouvrir le carnet d\'adresses')->color('gray')
                ->url(fn (): string => CustomerResource::getUrl())
                ->visible(fn (): bool => $this->actor()->checkPermissionTo(Permission::CustomersAddressBook->value)),
        ];
    }

    /**
     * « + Rappel pour un segment » (K-17) : super admin seul (D15).
     */
    private function segmentFollowUpAction(): Action
    {
        return Action::make('segmentFollowUp')->label('+ Rappel pour un segment')->color('gray')
            ->visible(fn (): bool => $this->showsSegments())
            ->modalHeading('Rappel pour un segment')
            ->modalDescription('Par exemple : relancer les clients inactifs. Le rappel s\'affiche dans « Suivi clients » de son responsable ; aucune notification n\'est envoyée.')
            ->modalSubmitActionLabel('Programmer')
            ->fillForm(fn (): array => ['assigned_to' => $this->actor()->id, 'due_on' => today()->toDateString()])
            ->schema(fn (): array => [
                Select::make('segment')->label('Segment')->required()
                    ->options(collect(CustomerSegment::cases())->mapWithKeys(fn (CustomerSegment $segment): array => [$segment->value => $segment->label()])->all()),
                TextInput::make('note')->label('Rappel')->required()->maxLength(ScheduleFollowUp::MAX_NOTE),
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    Select::make('assigned_to')->label('Responsable')->required()
                        ->options(fn (): array => app(ScheduleFollowUp::class)->assignees(segments: true)->pluck('name', 'id')->all()),
                    DatePicker::make('due_on')->label('À faire le')->required()->minDate(today()),
                ]),
            ])
            ->action(function (array $data, Action $action): void {
                try {
                    app(ScheduleFollowUp::class)->forSegment(CustomerSegment::from((string) $data['segment']), $data, $this->actor());
                } catch (CrmException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();

                    return;
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(collect($exception->errors())->flatten()->first() ?? 'Saisie invalide.')->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()->title('Rappel programmé.')->send();
            });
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
     * « Répondre » à un message de l'espace client (L-18) : le client lit la réponse signée
     * « Agence de … » ; « Clore la demande » traite aussi la réclamation liée.
     */
    public function replyAction(): Action
    {
        return Action::make('reply')->label('Répondre')->link()->size('sm')
            ->modalHeading(fn (array $arguments): string => 'Message en ligne · '.($this->message($arguments)->customer->displayName()))
            ->modalDescription(fn (array $arguments): string => $this->message($arguments)->subject)
            ->modalSubmitActionLabel('Envoyer la réponse')
            ->schema(fn (array $arguments): array => [
                Textarea::make('transcript')->label('Échanges')->rows(6)->disabled()->dehydrated(false)
                    ->default(app(CustomerMessageBoard::class)->transcript($this->message($arguments))),
                Textarea::make('body')->label('Votre réponse')->required()->rows(4)
                    ->minLength(ReplyToCustomerMessage::MIN_BODY)->maxLength(ReplyToCustomerMessage::MAX_BODY)
                    ->helperText('Lue par le client, signée « Agence de … ». Des faits seulement.'),
                Toggle::make('resolve')->label('Clore la demande')
                    ->helperText('Le client ne pourra plus répondre dans ce fil. Une réclamation liée passe « Traitée ».'),
            ])
            ->action(function (array $data, array $arguments, Action $action): void {
                try {
                    app(ReplyToCustomerMessage::class)->handle($this->message($arguments), (string) ($data['body'] ?? ''), (bool) ($data['resolve'] ?? false), $this->actor());
                } catch (CrmException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();

                    return;
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(collect($exception->errors())->flatten()->first() ?? 'Saisie invalide.')->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()->title('Réponse envoyée au client.')->send();
            });
    }

    /**
     * Message dans la portée de l'utilisateur (AgencyScope) ; 404 sinon.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function message(array $arguments): CustomerMessage
    {
        return CustomerMessage::query()->with(['customer', 'replies.author'])->findOrFail((int) ($arguments['message'] ?? 0));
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
