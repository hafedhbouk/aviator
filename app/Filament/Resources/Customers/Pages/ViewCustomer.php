<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Domain\Crm\Actions\AddRecommendation;
use App\Domain\Crm\Actions\RecordConsent;
use App\Domain\Crm\Actions\UpdateCustomer;
use App\Domain\Crm\AddressBook;
use App\Domain\Crm\CustomerCard;
use App\Domain\Crm\CustomerOverview;
use App\Domain\Crm\CustomerProfile;
use App\Domain\Crm\CustomerRecordAccess;
use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Crm\RecommendationHistory;
use App\Domain\Crm\RecommendationReasons;
use App\Enums\RecommendationLevel;
use App\Enums\RecommendationStatus;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Ui\Format;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/**
 * Fiche client (BO-Client-Fiche, K-01, K-07, K-13). Accès contrôlé par
 * CustomerPolicy::view (D60) : refus en 404, journalisé ; chaque ouverture est
 * inscrite au journal `customer_access` (identifiant du client et motif d'accès).
 * Contenu selon le profil : CustomerProfile ; vue d'ensemble des documents (K-02) dans la
 * portée de l'utilisateur : CustomerOverview. Recommandations : RecommendationHistory, AddRecommendation ; interactions au lot L8.
 *
 * @phpstan-import-type Card from CustomerCard
 * @phpstan-import-type Figures from CustomerOverview
 * @phpstan-import-type Entry from CustomerOverview
 * @phpstan-import-type Entry from RecommendationHistory as HistoryEntry
 */
class ViewCustomer extends ViewRecord
{
    protected static string $resource = CustomerResource::class;

    protected string $view = 'filament.resources.customers.view-customer';

    /** @var Card|null */
    private ?array $card = null;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        activity('customer_access')
            ->causedBy($this->actor())
            ->event('customer_record_viewed')
            ->withProperties(['customer_id' => $this->customer()->id, 'via' => app(CustomerRecordAccess::class)->via($this->actor(), $this->customer())])
            ->log('Fiche client consultée');
    }

    /**
     * Aucun formulaire sur la fiche : par défaut, ViewRecord y recopie tous les attributs du
     * modèle, envoyés au navigateur dans l'état Livewire (téléphone, e-mail, adresse…).
     * La fiche n'affiche que ce que CustomerProfile renvoie (RG-14).
     */
    protected function fillForm(): void
    {
        $this->data = [];
    }

    public function customer(): Customer
    {
        /** @var Customer $record */
        $record = $this->getRecord();

        return $record;
    }

    public function profile(): CustomerProfile
    {
        return new CustomerProfile($this->customer(), $this->actor());
    }

    /**
     * @return Card
     */
    public function card(): array
    {
        return $this->card ??= app(CustomerCard::class)->for($this->customer());
    }

    /**
     * Origine de l'alerte de vigilance ou de liste noire (K-10) : agence, date et motif ;
     * pour une proposition de liste noire en attente, la mention de la décision attendue (Q65).
     */
    public function alertDetails(): string
    {
        $card = $this->card();

        if ($card['alert_agency'] === null) {
            return '';
        }

        $reason = $card['alert_reason'] !== null ? ' : '.$card['alert_reason'] : '';
        $on = Format::date($card['alert_on']);

        return match (true) {
            $card['alert_pending'] => "Liste noire proposée par l'agence de {$card['alert_agency']} le {$on}{$reason} ; en attente de la décision du super admin (K-11).",
            $card['blacklisted'] => "Saisie par l'agence de {$card['alert_agency']} le {$on}{$reason}.",
            default => "Depuis le {$on} (agence de {$card['alert_agency']}){$reason}.",
        };
    }

    /**
     * @return Figures
     */
    public function figures(): array
    {
        return app(CustomerOverview::class)->figures($this->customer(), $this->actor());
    }

    /**
     * @return array{entries: list<Entry>, total: int}
     */
    public function documents(): array
    {
        return app(CustomerOverview::class)->documents($this->customer(), $this->actor());
    }

    /**
     * Lien vers le document, seulement si sa policy autorise l'utilisateur à l'ouvrir.
     *
     * @param  Entry  $entry
     */
    public function documentUrl(array $entry): ?string
    {
        $model = $entry['model'];
        $resource = match (true) {
            $model instanceof Reservation => ReservationResource::class,
            $model instanceof Contract => ContractResource::class,
            $model instanceof Invoice => InvoiceResource::class,
        };

        return $resource::canView($model) ? $resource::getUrl('view', ['record' => $model]) : null;
    }

    public function getTitle(): string|Htmlable
    {
        return $this->customer()->displayName();
    }

    /**
     * Initiales (jamais de portrait), nom, badge de recommandation (K-08).
     */
    public function getHeading(): string|Htmlable
    {
        $card = $this->card();

        return new HtmlString(Blade::render(
            '<span class="inline-flex flex-wrap items-center gap-3"><span aria-hidden="true" class="flex size-14 shrink-0 items-center justify-center rounded-pill border border-line bg-surface text-title-2 font-bold text-marine">{{ $initials }}</span><span>{{ $name }}</span>@if ($level)<x-av.badge :status="$level" />@endif</span>',
            ['initials' => $card['initials'], 'name' => $card['name'], 'level' => $card['level']],
        ));
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->profile()->subtitle();
    }

    /**
     * Aucun lien vers la liste des clients : c'est le carnet d'adresses, réservé au super
     * admin (RG-14) et livré au lot L5.
     *
     * @return array<string>
     */
    public function getBreadcrumbs(): array
    {
        return [];
    }

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            $this->editAction(),
            $this->consentAction(),
            $this->recommendAction(),
            Action::make('newReservation')->label('Nouvelle réservation')
                ->url(fn (): string => ReservationResource::getUrl('create', ['client' => $this->customer()->id]))
                ->visible(fn (): bool => ReservationResource::canCreate()),
        ];
    }

    private function editAction(): Action
    {
        $full = $this->profile()->fullAccess();

        return Action::make('edit')->label('Modifier')->color('gray')
            ->modalHeading('Modifier la fiche client')
            ->modalDescription($full
                ? 'Numéros de pièce et de permis : laissez vide pour conserver le numéro enregistré. Toute modification est journalisée.'
                : 'Identité, pièce et permis. Les coordonnées sont réservées au super admin (RG-14). Numéros : laissez vide pour conserver le numéro enregistré.')
            ->modalSubmitActionLabel('Enregistrer')
            ->fillForm(fn (): array => $this->formState())
            ->schema(fn (): array => $this->editSchema($full))
            ->action(function (array $data, Action $action): void {
                try {
                    app(UpdateCustomer::class)->handle($this->customer(), $data, $this->actor());
                } catch (CrmException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(collect($exception->errors())->flatten()->first() ?? 'Saisie invalide.')->send();
                    $action->halt();
                }

                $this->record = $this->customer()->refresh();
                $this->card = null;
                Notification::make()->success()->title('Fiche modifiée et inscrite au journal.')->send();
            });
    }

    /**
     * « + Recommandation » (BO-Client-Fiche, modale, K-08 à K-11) : niveau, motif de la liste
     * fermée (D62), contrat concerné. Liste noire saisie par l'admin ou une agence :
     * proposition au super admin (D61). Règles et droits : AddRecommendation.
     */
    private function recommendAction(): Action
    {
        $superAdmin = $this->actor()->hasProfile(Role::SuperAdmin);

        return Action::make('recommend')->label('+ Recommandation')->color('gray')
            ->modalHeading('Nouvelle recommandation')
            ->modalDescription('Historique en ajout seul (RG-16) : la recommandation remplace le niveau actuel sans effacer les précédentes. Visible dans les 4 agences, jamais par le client.')
            ->modalSubmitActionLabel('Enregistrer')
            ->schema(fn (): array => [
                Radio::make('level')->label('Niveau')->required()->live()
                    ->options(collect(RecommendationLevel::cases())->mapWithKeys(fn (RecommendationLevel $level): array => [$level->value => $level->glyph().' '.$level->label()])->all())
                    ->extraAttributes(['class' => 'av-radio-cards']),
                Callout::make('Proposition au super admin')->color('approval')
                    ->description('La mise sur liste noire sera proposée au super admin, qui la valide ou la refuse (K-11). En attendant, le client est affiché en vigilance dans les 4 agences.')
                    ->visible(fn (Get $get): bool => ! $superAdmin && $get('level') === RecommendationLevel::Blacklist->value),
                Select::make('reason_code')->label('Motif factuel')->required()->live()
                    ->options(app(RecommendationReasons::class)->options())
                    ->helperText('Liste à valider (Q17).'),
                Select::make('contract_id')->label('Contrat concerné')->placeholder('Aucun')
                    ->options(fn (): array => app(AddRecommendation::class)->visibleContracts($this->actor(), $this->customer())
                        ->limit(20)->pluck('number', 'id')->all()),
                Textarea::make('comment')->label('Commentaire factuel')->maxLength(2000)->rows(3)
                    ->required(fn (Get $get): bool => $get('reason_code') === RecommendationReasons::OTHER)
                    ->minLength(AddRecommendation::MIN_COMMENT_LENGTH)
                    ->helperText('Uniquement des faits : dates, montants, documents. Aucune opinion.'),
            ])
            ->action(function (array $data, Action $action): void {
                try {
                    $recommendation = app(AddRecommendation::class)->handle($this->customer(), $data, $this->actor());
                } catch (CrmException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();

                    return;
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(collect($exception->errors())->flatten()->first() ?? 'Saisie invalide.')->send();
                    $action->halt();

                    return;
                }

                $this->card = null;
                Notification::make()->success()
                    ->title($recommendation->status === RecommendationStatus::Proposed
                        ? 'Liste noire proposée au super admin.'
                        : 'Recommandation enregistrée.')
                    ->send();
            });
    }

    /**
     * @return list<HistoryEntry>
     */
    public function recommendations(): array
    {
        return app(RecommendationHistory::class)->of($this->customer());
    }

    private function consentAction(): Action
    {
        return Action::make('consent')
            ->label(fn (): string => $this->profile()->consentGranted() ? 'Retirer le consentement' : 'Enregistrer le consentement')
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Messages commerciaux (K-07)')
            ->modalDescription(fn (): string => $this->profile()->consentGranted()
                ? 'Le client retire son accord pour recevoir des notifications commerciales. L\'historique est conservé.'
                : 'Le client accepte de recevoir des notifications commerciales (notification push, espace client du lot 2). Ni SMS ni e-mail commercial.')
            ->action(function (): void {
                try {
                    app(RecordConsent::class)->handle($this->customer(), ! $this->profile()->consentGranted(), $this->actor());
                    Notification::make()->success()->title('Consentement enregistré.')->send();
                } catch (CrmException $exception) {
                    Notification::make()->warning()->title($exception->getMessage())->send();
                }
            });
    }

    /**
     * @return array<string, mixed>
     */
    private function formState(): array
    {
        $customer = $this->customer();

        return [
            'type' => $customer->type->value,
            'first_name' => $customer->first_name,
            'last_name' => $customer->last_name,
            'company_name' => $customer->company_name,
            'tax_id' => $customer->tax_id,
            'trade_register' => $customer->trade_register,
            'birth_date' => $customer->birth_date?->format('Y-m-d'),
            'nationality' => $customer->nationality,
            'id_document_type' => $customer->id_document_type ?? 'cin',
            'id_document_expires_at' => $customer->id_document_expires_at?->format('Y-m-d'),
            'acquisition_source' => $customer->acquisition_source,
        ] + ($this->profile()->fullAccess() ? [
            'phone' => $customer->phone,
            'email' => $customer->email,
            'address' => $customer->address,
            'city' => $customer->city,
            'country' => $customer->country,
            'referrer_customer_id' => $customer->referrer_customer_id,
        ] : []);
    }

    /**
     * @return list<Section>
     */
    private function editSchema(bool $full): array
    {
        $sections = [
            Section::make('Identité')->schema([
                Radio::make('type')->label('Type')->options(['individual' => 'Particulier', 'company' => 'Entreprise'])->inline()->live()->required(),
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    TextInput::make('first_name')->label('Prénom')->maxLength(100)->visible(fn (Get $get): bool => $get('type') !== 'company'),
                    TextInput::make('last_name')->label('Nom')->maxLength(100)->visible(fn (Get $get): bool => $get('type') !== 'company'),
                    TextInput::make('company_name')->label('Raison sociale')->maxLength(255)->visible(fn (Get $get): bool => $get('type') === 'company'),
                    TextInput::make('tax_id')->label('Matricule fiscal')->maxLength(32)->visible(fn (Get $get): bool => $get('type') === 'company'),
                    TextInput::make('trade_register')->label('RNE')->maxLength(64)->visible(fn (Get $get): bool => $get('type') === 'company'),
                    DatePicker::make('birth_date')->label('Date de naissance')->visible($full),
                    TextInput::make('nationality')->label('Nationalité (code pays)')->maxLength(2)->placeholder('TN'),
                    TextInput::make('acquisition_source')->label('Source d\'acquisition')->maxLength(32),
                ]),
            ]),
            Section::make('Pièce et permis')->schema([
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    Select::make('id_document_type')->label('Type de pièce')->options(CustomerProfile::ID_DOCUMENT_TYPES),
                    TextInput::make('id_document_number')->label('Numéro de pièce')->maxLength(64)->placeholder('inchangé'),
                    DatePicker::make('id_document_expires_at')->label('Pièce valide jusqu\'au'),
                    TextInput::make('license_number')->label('Ajouter un permis')->maxLength(64)
                        ->helperText('Particulier : il devient aussi conducteur (Q47).'),
                    DatePicker::make('license_expires_on')->label('Permis valide jusqu\'au'),
                ]),
            ]),
        ];

        if ($full) {
            $sections[] = Section::make('Coordonnées (super admin)')->schema([
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    TextInput::make('phone')->label('Téléphone')->tel()->maxLength(32),
                    TextInput::make('email')->label('E-mail')->email()->maxLength(255),
                    TextInput::make('address')->label('Adresse')->maxLength(255),
                    TextInput::make('city')->label('Ville')->maxLength(100),
                    TextInput::make('country')->label('Pays (code)')->maxLength(2),
                    // Parrain (K-13) : recherche dans le carnet, réservée au super admin (RG-14).
                    Select::make('referrer_customer_id')->label('Parrain')->searchable()->nullable()
                        ->getSearchResultsUsing(fn (string $search): array => app(AddressBook::class)
                            ->query($this->actor(), ['search' => $search])
                            ->whereKeyNot($this->customer()->id)
                            ->limit(10)->get()
                            ->mapWithKeys(fn (Customer $customer): array => [$customer->id => $customer->displayName()])->all())
                        ->getOptionLabelUsing(fn (mixed $value): ?string => Customer::query()->find($value)?->displayName()),
                ]),
            ]);
        }

        return $sections;
    }

    private function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
