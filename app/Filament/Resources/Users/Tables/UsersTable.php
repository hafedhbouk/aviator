<?php

namespace App\Filament\Resources\Users\Tables;

use App\Domain\Administration\Actions\SetUserActive;
use App\Domain\Administration\Exceptions\UserManagementException;
use App\Enums\AccountStatus;
use App\Enums\TwoFactorState;
use App\Filament\Resources\Users\Actions\SendPasswordResetLinkAction;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Settings\SecuritySettings;
use App\Support\Authorization\Role;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * Liste des comptes (BO-Users, J-01 à J-03, D92) : utilisateur, profil, agence, 2FA, dernière
 * connexion, statut ; « Réinitialiser » (lien de mot de passe) et « Désactiver » /
 * « Réactiver ». Aucune suppression, ni à l'unité ni en masse. Un clic sur la ligne ouvre la
 * fiche (profil, agence, remplacements).
 */
class UsersTable
{
    public static function configure(Table $table): Table
    {
        $requiredForAgencyUsers = app(SecuritySettings::class)->require_2fa_for_agency_users;

        return $table
            ->columns([
                ViewColumn::make('name')
                    ->label('Utilisateur')
                    ->view('filament.users.identity')
                    ->searchable(['name', 'email'])
                    ->sortable(),
                TextColumn::make('profile')
                    ->label('Profil')
                    ->state(fn (User $record): string => $record->profile()?->label() ?? 'Aucun')
                    ->color(fn (User $record): string => $record->hasProfile(Role::SuperAdmin) ? 'primary' : 'gray')
                    ->badge(),
                TextColumn::make('agency.name')
                    ->label('Agence')
                    ->placeholder('Toutes'),
                ViewColumn::make('two_factor')
                    ->label('2FA (J-03)')
                    ->view('filament.columns.status-badge')
                    ->state(fn (User $record): TwoFactorState => TwoFactorState::of($record, $requiredForAgencyUsers)),
                TextColumn::make('last_login_at')
                    ->label('Dernière connexion')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Jamais')
                    ->sortable(),
                ViewColumn::make('is_active')
                    ->label('Statut')
                    ->view('filament.columns.status-badge')
                    ->state(fn (User $record): AccountStatus => AccountStatus::of($record->is_active)),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Actif'),
            ])
            ->recordUrl(fn (User $record): ?string => auth()->user()?->can('update', $record) ? UserResource::getUrl('edit', ['record' => $record]) : null)
            ->recordActions([
                SendPasswordResetLinkAction::make(),
                self::activation(false),
                self::activation(true),
            ])
            ->toolbarActions([]);
    }

    private static function activation(bool $activate): Action
    {
        return Action::make($activate ? 'reactivate' : 'deactivate')
            ->label($activate ? 'Réactiver' : 'Désactiver')
            ->button()
            ->color($activate ? 'gray' : 'danger')
            ->outlined()
            ->requiresConfirmation()
            ->modalHeading($activate ? 'Réactiver le compte' : 'Désactiver le compte')
            ->modalDescription($activate
                ? 'Le titulaire pourra de nouveau se connecter.'
                : 'Toutes ses sessions sont coupées ; le compte n\'est pas supprimé et son historique reste dans le journal d\'audit.')
            ->visible(fn (User $record): bool => $record->is_active !== $activate
                && ! $record->hasProfile(Role::SuperAdmin)
                && ! $record->is(auth()->user()))
            ->action(function (User $record) use ($activate): void {
                /** @var User $actor */
                $actor = auth()->user();

                try {
                    app(SetUserActive::class)->handle($record, $activate, $actor);
                } catch (UserManagementException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title($activate ? 'Compte réactivé.' : 'Compte désactivé, sessions coupées.')->send();
            });
    }
}
