<?php

namespace App\Filament\Resources\SitePages\Pages;

use App\Domain\Site\Actions\PublishSitePage;
use App\Domain\Site\Actions\SaveSitePage;
use App\Domain\Site\SiteContent;
use App\Domain\Site\SiteException;
use App\Enums\SitePageStatus;
use App\Filament\Resources\SitePages\SitePageResource;
use App\Models\SitePage;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * Brouillon d'une page du site public. « Publier » enregistre d'abord la saisie en cours :
 * ce qui est à l'écran est ce qui part en ligne.
 *
 * @property SitePage $record
 */
class EditSitePage extends EditRecord
{
    protected static string $resource = SitePageResource::class;

    public function getTitle(): string
    {
        return 'Site public · '.$this->record->key->label();
    }

    public function getSubheading(): string
    {
        return $this->record->status()->label();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')->label('Aperçu du brouillon')->icon(Heroicon::OutlinedEye)->color('gray')
                ->tooltip('Montre le dernier brouillon enregistré.')
                ->url(fn (): string => route('filament.admin.site.preview.page', ['page' => $this->record->id]), shouldOpenInNewTab: true),
            Action::make('publish')->label('Enregistrer et publier')->icon(Heroicon::OutlinedGlobeAlt)
                ->requiresConfirmation()
                ->modalDescription('La saisie en cours est enregistrée, puis remplace la version visible sur le site.')
                ->action(fn () => $this->publish()),
            Action::make('withdraw')->label('Retirer du site')->icon(Heroicon::OutlinedEyeSlash)->color('danger')
                ->visible(fn (): bool => $this->record->status() !== SitePageStatus::Draft)
                ->requiresConfirmation()
                ->modalDescription('La page disparaît du site. Son brouillon est gardé.')
                ->action(fn () => $this->attempt(fn (User $actor): SitePage => app(PublishSitePage::class)->withdraw($this->record, $actor), 'Page retirée du site.')),
        ];
    }

    private function publish(): void
    {
        $this->attempt(function (User $actor): SitePage {
            // getState valide le formulaire : une saisie incomplète arrête tout, rien n'est publié.
            $page = app(SaveSitePage::class)->handle($this->record, $this->form->getState(), $actor);

            return app(PublishSitePage::class)->publish($page, $actor);
        }, 'Page publiée.');
    }

    /**
     * @param  callable(User): SitePage  $operation
     */
    private function attempt(callable $operation, string $success): void
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            $this->record = $operation($actor);
        } catch (SiteException $exception) {
            $this->record->refresh();
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        $this->fillForm();
        Notification::make()->success()->title($success)->send();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return SiteContent::fromArray($this->record->draft)->toArray();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var SitePage $record */
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return $this->record = app(SaveSitePage::class)->handle($record, $data, $actor);
        } catch (SiteException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            throw (new Halt)->rollBackDatabaseTransaction();
        }
    }

    /** Les images déposées ont été redessinées sous un autre nom : le formulaire reprend le brouillon enregistré. */
    protected function afterSave(): void
    {
        $this->fillForm();
    }

    protected function getSavedNotificationTitle(): string
    {
        return 'Brouillon enregistré. Le site ne change pas avant la publication.';
    }
}
