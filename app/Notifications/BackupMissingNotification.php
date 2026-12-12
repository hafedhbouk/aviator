<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Filament\Pages\ToolsPage;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Sauvegarde manquante (phase 10, lot L6, D101), aux super admins : aucune sauvegarde
 * réussie depuis plus de 26 h. Le push ne dit rien d'autre ; la date de la dernière
 * réussite ne figure que dans le centre de notifications.
 */
final class BackupMissingNotification extends AviatorNotification
{
    public const TITLE = 'Sauvegarde manquante';

    public const PUSH_TITLE = self::TITLE;

    public const PUSH_BODY = 'Aucune sauvegarde réussie depuis plus de 26 heures.';

    public function __construct(public readonly ?CarbonImmutable $lastSuccessAt) {}

    public function type(): NotificationType
    {
        return NotificationType::BackupMissing;
    }

    public function url(): string
    {
        return ToolsPage::getUrl();
    }

    protected function inApp(): FilamentNotification
    {
        $last = $this->lastSuccessAt === null
            ? 'Aucune sauvegarde n\'a encore réussi.'
            : 'Dernière sauvegarde réussie : '.Format::dateTime($this->lastSuccessAt).'.';

        return FilamentNotification::make()
            ->title(self::TITLE)
            ->body($last.' Lisez le bloc « Sauvegardes » et le fichier last-error.log du serveur, puis relancez la sauvegarde dans le terminal de cPanel.')
            ->danger();
    }
}
