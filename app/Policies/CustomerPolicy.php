<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Crm\CustomerRecordAccess;
use App\Models\Customer;
use App\Models\User;
use App\Support\Privacy\CustomerDataAccess;
use Illuminate\Auth\Access\Response;

/**
 * Clients (RG-14, D13). Carnet et exports : CustomerDataAccess ; fiche d'un client :
 * CustomerRecordAccess (D11, D60). Les deux journalisent les refus.
 */
class CustomerPolicy
{
    public function __construct(
        private readonly CustomerDataAccess $access,
        private readonly CustomerRecordAccess $records,
    ) {}

    /**
     * Liste des clients = carnet d'adresses : super admin uniquement.
     */
    public function viewAny(User $user): bool
    {
        return $this->access->canViewAddressBook($user);
    }

    /**
     * Fiche d'un client (D60) : super admin ; sinon accès ouvert par une recherche exacte
     * récente ou document actif dans l'agence. Refus en 404, pour ne pas révéler
     * l'existence d'un numéro deviné dans l'adresse (RG-14) ; refus journalisé.
     */
    public function view(User $user, Customer $customer): Response
    {
        return $this->records->allows($user, $customer)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Export d'un fichier clients, depuis n'importe quel écran.
     */
    public function export(User $user): bool
    {
        return $this->access->canExportCustomerFile($user);
    }

    /**
     * Un client n'est jamais supprimé : il est anonymisé (L-05, Q20).
     */
    public function delete(User $user, Customer $customer): bool
    {
        return false;
    }

    public function forceDelete(User $user, Customer $customer): bool
    {
        return false;
    }
}
