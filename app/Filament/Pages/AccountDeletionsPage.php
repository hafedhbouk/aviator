<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Crm\AccountErasure;
use App\Domain\Crm\Exceptions\CrmException;
use App\Models\CustomerAccount;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * « Suppressions de compte » (L-05, D119, lot L17) : demandes des clients de l'espace en ligne,
 * traitées par le super admin dans le délai paramétré (online.deletion_due_days, Q118).
 * Ouverte depuis « Suivi clients » ; hors menu (docs/ui/03-navigation.md §2 inchangé).
 * Règles : AccountErasure.
 */
class AccountDeletionsPage extends Page
{
    protected string $view = 'filament.pages.account-deletions';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Suppressions de compte';

    protected static ?string $slug = 'suppressions-de-compte';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && AccountErasure::allowed($user);
    }

    public function getSubheading(): string
    {
        return 'Demandes des clients de l\'espace en ligne · compte déjà fermé · factures, contrats et cautions conservés pendant la durée légale';
    }

    public function erasure(): AccountErasure
    {
        return app(AccountErasure::class);
    }

    public function eraseAction(): Action
    {
        return Action::make('erase')->label('Effacer les données')->size('sm')->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Effacer les données de ce compte ?')
            ->modalDescription('Compte, pièces envoyées, messages, commentaires des avis et coordonnées de la fiche sont effacés, sans retour possible. Factures, contrats et cautions restent, avec l\'identité imprimée sur les contrats.')
            ->modalSubmitActionLabel('Effacer définitivement')
            ->action(function (array $arguments): void {
                abort_unless(static::canAccess(), 403);

                $account = CustomerAccount::query()->where('ulid', (string) ($arguments['account'] ?? ''))->firstOrFail();
                /** @var User $actor */
                $actor = auth()->user();

                try {
                    $this->erasure()->erase($account, $actor);
                } catch (CrmException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title('Données effacées et inscrites au journal d’audit.')->send();
            });
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        return ['Clients', 'Suivi clients', 'Suppressions de compte'];
    }
}
