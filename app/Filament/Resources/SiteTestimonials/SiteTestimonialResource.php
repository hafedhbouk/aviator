<?php

namespace App\Filament\Resources\SiteTestimonials;

use App\Domain\Site\Actions\SaveSiteTestimonial;
use App\Domain\Site\SiteException;
use App\Enums\TestimonialSource;
use App\Filament\Clusters\SettingsCluster;
use App\Filament\Concerns\FrenchTitles;
use App\Filament\Resources\SiteTestimonials\Pages\ManageSiteTestimonials;
use App\Models\Agency;
use App\Models\SiteTestimonial;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Avis clients du site public (D134, lot R6), sur une seule page : saisie en fenêtre
 * (SaveSiteTestimonial), publication et retrait par une action distincte, refusée sans la date
 * de l'accord du client. L'aperçu montre aussi les avis non publiés (D138).
 */
class SiteTestimonialResource extends Resource
{
    use FrenchTitles;

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $navigationLabel = 'Site public : avis';

    protected static ?int $navigationSort = 26;

    protected static ?string $slug = 'site-avis';

    protected static ?string $model = SiteTestimonial::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $modelLabel = 'avis client';

    protected static ?string $pluralModelLabel = 'avis clients';

    protected static ?string $recordTitleAttribute = 'first_name';

    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('first_name')->label('Prénom')->required()->maxLength(40),
            TextInput::make('last_initial')->label('Initiale du nom')->maxLength(1)
                ->helperText('Une lettre : le nom complet n\'est jamais affiché.'),
            Textarea::make('text')->label('Texte de l\'avis')->required()->rows(4)->maxLength(SaveSiteTestimonial::MAX_TEXT)->columnSpanFull()
                ->helperText('Les mots du client, sans les modifier sur le fond.'),
            Select::make('rating')->label('Note')->options([5 => '5 sur 5', 4 => '4 sur 5', 3 => '3 sur 5', 2 => '2 sur 5', 1 => '1 sur 5'])->placeholder('Sans note'),
            Select::make('agency_id')->label('Agence')->options(fn (): array => Agency::query()->orderBy('city')->pluck('city', 'id')->all())->placeholder('Aucune'),
            DatePicker::make('reviewed_on')->label('Date de l\'avis')->required()->maxDate(now()),
            Select::make('source')->label('Origine')->options(TestimonialSource::options())->required(),
            Section::make('Accord du client')->columnSpanFull()->columns(2)
                ->description('Obligatoire pour publier. Jamais affiché sur le site.')
                ->schema([
                    DatePicker::make('consent_on')->label('Date de l\'accord')->maxDate(now()),
                    TextInput::make('consent_note')->label('Précision')->maxLength(300)->placeholder('Accord écrit sur la fiche de retour'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('reviewed_on', 'desc')
            ->columns([
                TextColumn::make('first_name')->label('Client')
                    ->formatStateUsing(fn (SiteTestimonial $record): string => trim($record->first_name.' '.($record->last_initial === null ? '' : mb_strtoupper($record->last_initial).'.'))),
                TextColumn::make('text')->label('Avis')->limit(80)->wrap(),
                TextColumn::make('reviewed_on')->label('Date')->date('d/m/Y')->sortable(),
                IconColumn::make('consent_on')->label('Accord')->boolean()->state(fn (SiteTestimonial $record): bool => $record->consent_on !== null),
                IconColumn::make('is_published')->label('Publié')->boolean(),
            ])
            ->headerActions([
                Action::make('preview')->label('Aperçu de l\'accueil')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->url(fn (): string => route('filament.admin.site.preview.testimonials'), shouldOpenInNewTab: true),
            ])
            ->recordActions([
                Action::make('togglePublished')
                    ->label(fn (SiteTestimonial $record): string => $record->is_published ? 'Retirer du site' : 'Publier')
                    ->requiresConfirmation()
                    ->action(fn (SiteTestimonial $record): SiteTestimonial => self::attempt(
                        fn (User $actor): SiteTestimonial => app(SaveSiteTestimonial::class)->setPublished($record, ! $record->is_published, $actor),
                    )),
                EditAction::make()
                    ->mutateRecordDataUsing(fn (array $data): array => self::fill($data))
                    ->using(fn (SiteTestimonial $record, array $data): SiteTestimonial => self::save($record, $data)),
            ])
            ->emptyStateHeading('Aucun avis')
            ->emptyStateDescription('Un avis se publie seulement avec l\'accord du client.')
            ->toolbarActions([]);
    }

    /**
     * Origine par sa valeur, pour la liste du formulaire.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function fill(array $data): array
    {
        $source = $data['source'] ?? null;
        $data['source'] = $source instanceof TestimonialSource ? $source->value : $source;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function save(?SiteTestimonial $testimonial, array $data): SiteTestimonial
    {
        return self::attempt(fn (User $actor): SiteTestimonial => app(SaveSiteTestimonial::class)->handle($testimonial, $data, $actor));
    }

    /**
     * @param  callable(User): SiteTestimonial  $operation
     */
    private static function attempt(callable $operation): SiteTestimonial
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return $operation($actor);
        } catch (SiteException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            throw new Halt;
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSiteTestimonials::route('/'),
        ];
    }
}
