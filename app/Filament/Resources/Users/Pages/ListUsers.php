<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\View\View;

/**
 * Utilisateurs et droits (BO-Users, D92) : liste des comptes, puis matrice des rôles et
 * permissions lue en base.
 */
class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    public function getTitle(): string
    {
        return 'Utilisateurs et droits';
    }

    public function getSubheading(): string
    {
        return 'Gérés par le super admin uniquement (J-01, J-02) · les droits sont contrôlés côté serveur sur chaque action';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('+ Nouvel utilisateur'),
        ];
    }

    public function getFooter(): ?View
    {
        return view('filament.users.permission-matrix');
    }
}
