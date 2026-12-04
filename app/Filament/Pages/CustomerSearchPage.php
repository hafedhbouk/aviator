<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Crm\Actions\CreateCounterCustomer;
use App\Domain\Crm\CustomerCard;
use App\Domain\Crm\CustomerSearch;
use App\Domain\Crm\Exceptions\CrmException;
use App\Filament\Forms\CounterCustomerFields;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\User;
use App\Support\Authorization\Permission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * « Rechercher un client » (BO-CRM-Recherche, K-04, K-05, K-10, RG-14), pour les trois
 * profils. Un critère, une valeur exacte, une recherche : CustomerSearch (journalisée,
 * limitée à 30 par heure, sans recherche partielle) ; chaque client trouvé ouvre sa
 * fiche à l'utilisateur (D60). Carte du résultat limitée au contrat (CustomerCard).
 * « + Nouveau client » : CreateCounterCustomer (D40, doublons par empreinte).
 *
 * @phpstan-import-type Card from CustomerCard
 */
class CustomerSearchPage extends Page
{
    /** Critères dans l'ordre de la maquette ; libellés du contrôle segmenté. */
    public const CRITERIA = [
        'id_document' => ['Pièce d’identité', 'ex. CIN 0841 2456'],
        'license' => ['Permis', 'ex. 07/123456'],
        'phone' => ['Téléphone', 'ex. 22 123 456'],
        'name' => ['Nom exact', 'Prénom et nom complets'],
    ];

    protected string $view = 'filament.pages.customer-search';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    protected static ?string $navigationLabel = 'Recherche de clients';

    protected static ?string $title = 'Rechercher un client';

    protected static ?string $slug = 'recherche-clients';

    public string $criterion = 'id_document';

    public string $value = '';

    /**
     * Résultat de la dernière recherche ; null avant toute recherche.
     *
     * @var list<Card>|null
     */
    public ?array $results = null;

    /** Message de la création au comptoir (client créé ou déjà connu). */
    public ?string $notice = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::CustomersViewNames->value) ?? false;
    }

    public function getSubheading(): string
    {
        return 'Recherche exacte uniquement : aucune liste complète ni export pour les agences (K-04, RG-14)';
    }

    public function search(): void
    {
        $this->notice = null;
        $this->resetErrorBag();

        if (! array_key_exists($this->criterion, self::CRITERIA)) {
            $this->criterion = 'id_document';
        }

        if (trim($this->value) === '') {
            throw ValidationException::withMessages(['value' => 'Saisissez une valeur exacte : aucun résultat sans critère.']);
        }

        try {
            $this->results = app(CustomerSearch::class)->search($this->actor(), $this->criterion, $this->value);
        } catch (CrmException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->persistent()->send();
        }
    }

    public function updatedCriterion(): void
    {
        $this->resetErrorBag();
    }

    public function newReservationUrl(int $customerId): ?string
    {
        return ReservationResource::canCreate() ? ReservationResource::getUrl('create', ['client' => $customerId]) : null;
    }

    public function recordUrl(int $customerId): string
    {
        return CustomerResource::getUrl('view', ['record' => $customerId]);
    }

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [$this->newCustomerAction()];
    }

    public function newCustomerAction(): Action
    {
        return Action::make('newCustomer')->label('+ Nouveau client')
            ->modalHeading('Nouveau client')
            ->modalDescription(CounterCustomerFields::DESCRIPTION)
            ->modalSubmitActionLabel('Créer le client')
            ->schema(CounterCustomerFields::schema())
            ->action(function (array $data, Action $action): void {
                try {
                    $result = app(CreateCounterCustomer::class)->handle($data, $this->actor());
                } catch (CrmException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();

                    return;
                }

                $this->results = [app(CustomerCard::class)->for($result['customer'])];
                $this->notice = match (true) {
                    ! $result['created'] => 'Client déjà connu : aucune nouvelle fiche, la fiche existante est affichée.',
                    $result['phone_matches'] > 0 => "Client créé. Attention : ce téléphone figure déjà sur {$result['phone_matches']} autre(s) fiche(s).",
                    default => 'Client créé.',
                };

                Notification::make()->title($result['created'] ? 'Client créé.' : 'Client déjà connu.')
                    ->status($result['created'] ? 'success' : 'info')->send();
            });
    }

    private function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
