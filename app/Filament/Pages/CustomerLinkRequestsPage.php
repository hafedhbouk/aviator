<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Availability\Actions\CloseReservation;
use App\Domain\Crm\AccountLinkBoard;
use App\Domain\Crm\Actions\ReviewAccountLink;
use App\Domain\Crm\Exceptions\CrmException;
use App\Enums\CustomerRequestStatus;
use App\Enums\CustomerRequestType;
use App\Models\CustomerRequest;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;

/**
 * « Rattachements en ligne » (L-02, D112) : demandes de rattachement d'un compte de l'espace
 * client à une fiche, pour l'agence de la fiche (AgencyScope). Ouverte depuis le tableau
 * « Aujourd'hui » et la notification ; hors menu (docs/ui/03-navigation.md §2 inchangé).
 * Règles : AccountLinkBoard, ReviewAccountLink.
 */
class CustomerLinkRequestsPage extends Page
{
    protected string $view = 'filament.pages.customer-link-requests';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Rattachements en ligne';

    protected static ?string $slug = 'rattachements-en-ligne';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User;
    }

    public function getSubheading(): string
    {
        return 'Comptes de l\'espace client à relier à une fiche de votre agence · vérifiez l\'identité avant de valider';
    }

    public function board(): AccountLinkBoard
    {
        return app(AccountLinkBoard::class);
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        return ['Clients', 'Rattachements en ligne'];
    }

    public function acceptAction(): Action
    {
        return Action::make('accept')->label('Valider')->size('sm')
            ->requiresConfirmation()
            ->modalHeading('Rattacher ce compte à la fiche ?')
            ->modalDescription(fn (array $arguments): string => 'Compte de « '.$this->linkRequest($arguments)->account->name.' » relié à la fiche « '
                .($this->linkRequest($arguments)->customer?->displayName() ?? '').' » : le client verra ses locations, factures et cautions. '
                .'Validez seulement après avoir vérifié son identité, au comptoir ou par téléphone.')
            ->modalSubmitActionLabel('Valider le rattachement')
            ->action(function (array $arguments, Action $action): void {
                try {
                    app(ReviewAccountLink::class)->accept($this->linkRequest($arguments), $this->actor());
                } catch (CrmException|ValidationException $exception) {
                    $this->showFailure($exception, $action);

                    return;
                }

                Notification::make()->success()->title('Compte rattaché à la fiche. Client prévenu.')->send();
            });
    }

    public function refuseAction(): Action
    {
        return Action::make('refuse')->label('Refuser')->size('sm')->color('danger')->outlined()
            ->schema([
                Textarea::make('reason')->label('Motif (obligatoire, non communiqué au client)')->required()
                    ->minLength(CloseReservation::MIN_REASON_LENGTH)->maxLength(1000),
            ])
            ->modalHeading('Refuser le rattachement ?')
            ->modalDescription('Le client lit seulement que l\'agence n\'a pas pu rattacher son compte ; il peut refaire une demande.')
            ->modalSubmitActionLabel('Refuser')
            ->action(function (array $data, array $arguments, Action $action): void {
                try {
                    app(ReviewAccountLink::class)->refuse($this->linkRequest($arguments), (string) ($data['reason'] ?? ''), $this->actor());
                } catch (CrmException|ValidationException $exception) {
                    $this->showFailure($exception, $action);

                    return;
                }

                Notification::make()->success()->title('Rattachement refusé. Client prévenu.')->send();
            });
    }

    /**
     * Demande ouverte dans la portée de l'utilisateur (AgencyScope) ; 404 sinon.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function linkRequest(array $arguments): CustomerRequest
    {
        return CustomerRequest::query()->with(['account', 'customer'])
            ->where('type', CustomerRequestType::Link->value)
            ->where('status', CustomerRequestStatus::Open->value)
            ->where('ulid', (string) ($arguments['request'] ?? ''))
            ->firstOrFail();
    }

    private function showFailure(CrmException|ValidationException $exception, Action $action): void
    {
        $message = $exception instanceof ValidationException
            ? (string) (collect($exception->errors())->flatten()->first() ?? 'Saisie invalide.')
            : $exception->getMessage();

        Notification::make()->danger()->title($message)->send();
        $action->halt();
    }

    private function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
