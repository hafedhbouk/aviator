<?php

declare(strict_types=1);

namespace App\Filament\Resources\Customers\Pages;

use App\Domain\Crm\AddressBook;
use App\Filament\Pages\CustomerSearchPage;
use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Customer;
use App\Models\User;
use App\Support\Authorization\Permission;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Carnet d'adresses (BO-Carnet, K-03, RG-14, scénario de recette 13).
 *
 * - Super admin : liste complète, filtres, export Excel ; ouverture et export journalisés.
 * - Admin et agence : la page s'ouvre sur l'état « accès refusé » (fiche UI : `forbidden`),
 *   la tentative est inscrite au journal `customer_access`, et aucune ligne n'est lue :
 *   la requête de la table est vide et l'export refusé par le domaine (AddressBook).
 *
 * @phpstan-import-type Stats from AddressBook
 */
class ListCustomers extends ListRecords
{
    protected static string $resource = CustomerResource::class;

    protected string $view = 'filament.resources.customers.list-customers';

    /** @var array<int, Stats>|null chiffres des lignes de la page affichée */
    private ?array $stats = null;

    public function mount(): void
    {
        // Ouverture journalisée, ou refus journalisé (scénario 13).
        app(AddressBook::class)->open($this->actor());

        parent::mount();
    }

    /**
     * Contrôlé à chaque requête Livewire, sans journal (seule l'ouverture est journalisée).
     */
    public function allowed(): bool
    {
        return $this->actor()->checkPermissionTo(Permission::CustomersAddressBook->value);
    }

    /**
     * @return Builder<Customer>
     */
    public function addressBookQuery(): Builder
    {
        return $this->allowed()
            ? app(AddressBook::class)->query($this->actor())
            : Customer::query()->whereKey([]);
    }

    /**
     * @return Stats
     */
    public function stats(Customer $customer): array
    {
        if ($this->stats === null || ! isset($this->stats[$customer->id])) {
            $this->stats = app(AddressBook::class)->stats($this->getTableRecords());
        }

        return $this->stats[$customer->id];
    }

    public function getTitle(): string|Htmlable
    {
        return 'Carnet d\'adresses';
    }

    public function getSubheading(): ?string
    {
        return $this->allowed()
            ? number_format(Customer::query()->count(), 0, ',', "\u{202F}").' clients · réservé au super admin (K-03)'
            : null;
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [CustomerSearchPage::getUrl() => 'Clients', 'Carnet d\'adresses'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Exporter en Excel')
                ->visible(fn (): bool => $this->allowed())
                ->requiresConfirmation()
                ->modalHeading(fn (): string => 'Exporter '.number_format($this->getFilteredTableQuery()?->count() ?? 0, 0, ',', "\u{202F}").' clients ?')
                ->modalDescription('Le fichier contient des données personnelles (coordonnées, numéros de pièce et de permis). L\'export sera inscrit au journal d\'audit avec la date, l\'heure et les filtres appliqués. Conservez le fichier en lieu sûr.')
                ->modalSubmitActionLabel('Exporter')
                ->action(function (): BinaryFileResponse {
                    $file = app(AddressBook::class)->export($this->actor(), $this->exportFilters());

                    return response()->download($file['path'], $file['name'])->deleteFileAfterSend();
                }),
        ];
    }

    /**
     * Filtres de la table, dans le format d'AddressBook.
     *
     * @return array{search?: string|null, agency_id?: int|string|null, type?: string|null, level?: string|null, consent?: string|null, segment?: string|null}
     */
    private function exportFilters(): array
    {
        $value = fn (string $name): ?string => is_scalar($this->tableFilters[$name]['value'] ?? null) ? (string) $this->tableFilters[$name]['value'] : null;

        return [
            'search' => $this->getTableSearch(),
            'agency_id' => $value('agency'),
            'type' => $value('type'),
            'level' => $value('level'),
            'consent' => $value('consent'),
            'segment' => $value('segment'),
        ];
    }

    public function profileLabel(): string
    {
        return $this->actor()->profile()?->label() ?? 'Utilisateur';
    }

    private function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
