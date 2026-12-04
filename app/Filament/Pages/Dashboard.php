<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Pages\Dashboard\DashboardBoard;
use App\Filament\Widgets\ApprovalQueue;
use App\Models\User;
use App\Support\Authorization\Role;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Tableau de bord du super admin (BO-Dashboard-SA, file d'approbations) et de l'admin du
 * siège (BO-Dashboard-Admin, « À traiter au siège »). Les tuiles et graphiques des
 * statistiques arrivent en phase 9 (décision C5) : aucun chiffre factice n'est affiché.
 */
class Dashboard extends BaseDashboard
{
    private ?DashboardBoard $board = null;

    public function board(): DashboardBoard
    {
        return $this->board ??= new DashboardBoard;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Vue d’ensemble des agences · '.$this->board()->period();
    }

    /**
     * @return list<class-string>
     */
    public function getWidgets(): array
    {
        return [ApprovalQueue::class];
    }

    public function content(Schema $schema): Schema
    {
        $user = auth()->user();

        return $schema->components([
            $this->getWidgetsContentComponent(),
            View::make('filament.pages.dashboard-cards')->viewData(fn (): array => [
                'board' => $this->board(),
                'headOffice' => $user instanceof User && $user->profile() === Role::Admin,
            ]),
        ]);
    }
}
