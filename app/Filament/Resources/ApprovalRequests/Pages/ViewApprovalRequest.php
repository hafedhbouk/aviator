<?php

namespace App\Filament\Resources\ApprovalRequests\Pages;

use App\Domain\Approvals\Actions\DecideApproval;
use App\Domain\Approvals\Exceptions\ApprovalException;
use App\Filament\Concerns\DocumentHeading;
use App\Filament\Resources\ApprovalRequests\ApprovalRequestResource;
use App\Filament\Widgets\ApprovalQueue;
use App\Models\ApprovalRequest;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;

/**
 * Décision du super admin (P5, étape 5) : approuver, commentaire facultatif ; refuser,
 * commentaire obligatoire. Le contrôle du droit et de l'état est fait par le domaine
 * (DecideApproval), même si le bouton est affiché par erreur ou la requête falsifiée.
 * Titre « type · document » et ordre Refuser puis Approuver de la carte d'approbation
 * (BO-Dashboard-SA-Mobile, C37).
 */
class ViewApprovalRequest extends ViewRecord
{
    use DocumentHeading;

    protected static string $resource = ApprovalRequestResource::class;

    /**
     * Boutons de décision affichés : droit de décider à l'ouverture de la fiche, retiré après
     * une décision ou un conflit. Figé pour que la confirmation d'une demande tranchée
     * ailleurs entre-temps arrive jusqu'au domaine, qui la refuse (message « déjà traitée »)
     * au lieu d'être ignorée en silence. Le domaine (DecideApproval) contrôle droit et état.
     */
    #[Locked]
    public bool $decidable = false;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->decidable = auth()->user()?->can('decide', $this->getRecord()) ?? false;
    }

    public function getTitle(): string|Htmlable
    {
        /** @var ApprovalRequest $record */
        $record = $this->getRecord();
        $document = $record->payload['document_number'] ?? null;

        return $record->type->label().(is_string($document) && $document !== '' ? ' · '.$document : '');
    }

    public function getSubheading(): string|Htmlable|null
    {
        /** @var ApprovalRequest $record */
        $record = $this->getRecord();

        return self::headingLine($record->status, ['agence de '.($record->agency->name ?? '—')]);
    }

    public function getBreadcrumb(): string
    {
        return 'Demande';
    }

    protected function getHeaderActions(): array
    {
        $canDecide = fn (): bool => $this->decidable;

        return [
            Action::make('reject')
                ->label('Refuser')
                ->icon(Heroicon::OutlinedXMark)
                ->color('gray')
                ->modalHeading('Refuser la demande ?')
                ->modalSubmitActionLabel('Refuser')
                ->visible($canDecide)
                ->schema([
                    Textarea::make('comment')->label('Motif du refus (obligatoire)')->required()
                        ->minLength(DecideApproval::MIN_COMMENT_LENGTH)->maxLength(1000),
                ])
                ->action(fn (ApprovalRequest $record, array $data) => $this->decide(
                    fn (User $actor) => app(DecideApproval::class)->reject($record, $actor, $data['comment'] ?? null),
                    'refusée',
                )),
            Action::make('approve')
                ->label('Approuver')
                ->icon(Heroicon::OutlinedCheck)
                ->modalHeading('Approuver la demande ?')
                ->modalSubmitActionLabel('Approuver')
                ->visible($canDecide)
                ->schema([
                    Textarea::make('comment')->label('Commentaire (facultatif)')->maxLength(1000),
                ])
                ->action(fn (ApprovalRequest $record, array $data) => $this->decide(
                    fn (User $actor) => app(DecideApproval::class)->approve($record, $actor, $data['comment'] ?? null),
                    'approuvée',
                )),
        ];
    }

    /**
     * @param  callable(User): mixed  $decision
     */
    private function decide(callable $decision, string $outcome): void
    {
        /** @var User $actor */
        $actor = auth()->user();
        /** @var ApprovalRequest $record */
        $record = $this->getRecord();

        try {
            $decision($actor);
        } catch (ApprovalException $exception) {
            // Tranchée ailleurs entre-temps (état « Conflit ») : fenêtre fermée, fiche
            // rafraîchie, boutons masqués. Sinon, la fenêtre reste ouverte pour corriger.
            if (! $record->refresh()->isPending()) {
                $this->decidable = false;
                Notification::make()->danger()->title(ApprovalQueue::ALREADY_DECIDED)->body($exception->getMessage())->send();

                return;
            }

            Notification::make()->danger()->title($exception->getMessage())->send();

            throw new Halt;
        }

        $record->refresh();
        $this->decidable = false;
        Notification::make()->success()
            ->title($record->type->shortLabel().' '.$outcome)
            ->body('L’agence de '.($record->agency->name ?? '—').' a été prévenue.')
            ->send();
    }
}
