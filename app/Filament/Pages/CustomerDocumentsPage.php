<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Availability\Actions\CloseReservation;
use App\Domain\Crm\Actions\ReviewCustomerDocument;
use App\Domain\Crm\CustomerDocumentBoard;
use App\Domain\Crm\Exceptions\CrmException;
use App\Models\CustomerDocument;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * « Pièces envoyées en ligne » (L-04, D118) : permis et pièces d'identité envoyés depuis
 * l'espace client, à vérifier avant le départ. Ouverte depuis « Aujourd'hui » et la fiche du
 * client ; hors menu (docs/ui/03-navigation.md §2 inchangé). Règles : CustomerDocumentBoard,
 * ReviewCustomerDocument.
 */
class CustomerDocumentsPage extends Page
{
    protected string $view = 'filament.pages.customer-documents';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Pièces envoyées en ligne';

    protected static ?string $slug = 'pieces-en-ligne';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User;
    }

    public function getSubheading(): string
    {
        return 'Pièces des clients de vos réservations et contrats · comparez la photo à l\'original avant de valider';
    }

    /**
     * @return Collection<int, CustomerDocument>
     */
    public function pending(): Collection
    {
        return app(CustomerDocumentBoard::class)->pending($this->actor());
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        return ['Clients', 'Pièces envoyées en ligne'];
    }

    public function verifyAction(): Action
    {
        return Action::make('verify')->label('Vérifiée')->size('sm')
            ->schema([
                DatePicker::make('valid_until')->label('Fin de validité (facultatif)')->native()->minDate(today())
                    ->helperText('Date imprimée sur la pièce ; laissez vide si elle n\'en a pas.'),
            ])
            ->modalHeading('Pièce conforme ?')
            ->modalDescription('Validez seulement après avoir comparé la photo à l\'original ou au client. La pièce paraît alors sur la fiche.')
            ->modalSubmitActionLabel('Marquer vérifiée')
            ->action(function (array $data, array $arguments, Action $action): void {
                try {
                    app(ReviewCustomerDocument::class)->verify($this->document($arguments), isset($data['valid_until']) ? (string) $data['valid_until'] : null, $this->actor());
                } catch (CrmException|ValidationException $exception) {
                    $this->showFailure($exception, $action);

                    return;
                }

                Notification::make()->success()->title('Pièce vérifiée. Client prévenu.')->send();
            });
    }

    public function rejectAction(): Action
    {
        return Action::make('reject')->label('Refuser')->size('sm')->color('danger')->outlined()
            ->schema([
                Textarea::make('reason')->label('Motif, lu par le client')->required()
                    ->minLength(CloseReservation::MIN_REASON_LENGTH)->maxLength(ReviewCustomerDocument::REASON_MAX)
                    ->helperText('Par exemple : photo floue, pièce coupée, pièce expirée.'),
            ])
            ->modalHeading('Refuser la pièce ?')
            ->modalDescription('Le client lit ce motif dans son espace et peut envoyer une nouvelle pièce.')
            ->modalSubmitActionLabel('Refuser')
            ->action(function (array $data, array $arguments, Action $action): void {
                try {
                    app(ReviewCustomerDocument::class)->reject($this->document($arguments), (string) ($data['reason'] ?? ''), $this->actor());
                } catch (CrmException|ValidationException $exception) {
                    $this->showFailure($exception, $action);

                    return;
                }

                Notification::make()->success()->title('Pièce refusée. Client prévenu.')->send();
            });
    }

    /**
     * Pièce accessible à l'utilisateur ; 404 sinon.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function document(array $arguments): CustomerDocument
    {
        $document = app(CustomerDocumentBoard::class)->find($this->actor(), (string) ($arguments['document'] ?? ''));
        abort_if($document === null, 404);

        return $document;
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
