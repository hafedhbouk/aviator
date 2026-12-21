<?php

namespace App\Filament\Resources\SitePages;

use App\Enums\ContactSubject;
use App\Enums\ServiceIcon;
use App\Enums\SitePageKey;
use App\Enums\SitePageStatus;
use App\Filament\Clusters\SettingsCluster;
use App\Filament\Concerns\FrenchTitles;
use App\Filament\Forms\SiteImageField;
use App\Filament\Resources\SitePages\Pages\EditSitePage;
use App\Filament\Resources\SitePages\Pages\ListSitePages;
use App\Filament\Tables\StatusColumn;
use App\Models\SitePage;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Pages du site public (avenant D122, D127) : cinq pages fixes, modifiées par le super admin
 * (SaveSitePage), publiées ou retirées par une action distincte (PublishSitePage).
 */
class SitePageResource extends Resource
{
    use FrenchTitles;

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $navigationLabel = 'Site public : pages';

    protected static ?int $navigationSort = 24;

    protected static ?string $slug = 'site-pages';

    protected static ?string $model = SitePage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?string $modelLabel = 'page du site';

    protected static ?string $pluralModelLabel = 'pages du site';

    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        /** @var SitePage|null $page */
        $page = $schema->getRecord();
        $key = $page->key ?? SitePageKey::Home;

        $block = match ($key) {
            SitePageKey::Figures => [
                TextInput::make('title')->label('Chiffre affiché')->required()->maxLength(20)->placeholder('12 ans'),
                TextInput::make('text')->label('Légende')->required()->maxLength(120)->placeholder('d\'expérience'),
            ],
            SitePageKey::Guarantees => [
                TextInput::make('title')->label('Engagement')->required()->maxLength(150)->placeholder('Paiement à l\'agence'),
                TextInput::make('text')->label('Précision')->required()->maxLength(120)->placeholder('Aucune carte demandée en ligne'),
            ],
            default => [
                TextInput::make('title')->label($key === SitePageKey::Faq ? 'Question' : 'Titre')->required()->maxLength(150),
                Textarea::make('text')->label($key === SitePageKey::Faq ? 'Réponse' : 'Texte')->required()->rows(4)->maxLength(3000)
                    ->helperText('Texte simple ; une ligne vide sépare deux paragraphes.'),
            ],
        };

        if ($key->requiresSource()) {
            $block[] = TextInput::make('source')->label('Source interne')->required()->maxLength(300)
                ->helperText('Jamais affichée sur le site : d\'où vient cette affirmation (registre du commerce, statistiques du parc, conditions de location…). Aucun chiffre ni engagement sans source.');
        }

        if ($key->hasServiceCards()) {
            $block[] = Select::make('icon')->label('Icône')->options(ServiceIcon::options())->placeholder('Aucune icône');
            $block[] = Select::make('subject')->label('Sujet du devis')->options(ContactSubject::options())->placeholder('Pas de lien « Demander un devis »')
                ->helperText('Le lien « Demander un devis » de la carte ouvre le formulaire de contact avec ce sujet déjà choisi.');
        }

        if ($key->allowsImages()) {
            $block[] = SiteImageField::make('image');
        }

        return $schema->columns(1)->components([
            Section::make('Page')->schema([
                TextInput::make('title')->label('Titre')->required()->maxLength(120),
                Textarea::make('intro')->label('Introduction')->rows(2)->maxLength(500),
            ]),
            Section::make('Blocs')
                ->description('Affichés dans cet ordre. Au plus '.$key->maxBlocks().'.')
                ->schema([
                    Repeater::make('blocks')->hiddenLabel()
                        ->schema($block)
                        ->defaultItems(0)
                        ->maxItems($key->maxBlocks())
                        ->reorderableWithButtons()
                        ->collapsible()
                        ->itemLabel(fn (array $state): string => filled($state['title'] ?? null) ? (string) $state['title'] : $key->blockLabel())
                        ->addActionLabel($key->addBlockLabel()),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->paginated(false)
            ->columns([
                TextColumn::make('key')->label('Page')->formatStateUsing(fn (SitePageKey $state): string => $state->label()),
                StatusColumn::make('status')->label('État')
                    ->state(fn (SitePage $record): SitePageStatus => $record->status()),
                TextColumn::make('published_at')->label('Publiée le')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextColumn::make('publisher.name')->label('Par')->placeholder('—'),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSitePages::route('/'),
            'edit' => EditSitePage::route('/{record}/edit'),
        ];
    }
}
