<?php

namespace App\Filament\Resources\SiteOffers;

use App\Domain\Site\Actions\SaveSiteOffer;
use App\Domain\Site\SiteException;
use App\Enums\SiteOfferStatus;
use App\Filament\Clusters\SettingsCluster;
use App\Filament\Concerns\FrenchTitles;
use App\Filament\Forms\SiteImageField;
use App\Filament\Resources\SiteOffers\Pages\ManageSiteOffers;
use App\Filament\Tables\StatusColumn;
use App\Models\SiteOffer;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Offres du moment du site public (D129), sur une seule page : création et modification en
 * fenêtre (SaveSiteOffer), publication et retrait par une action distincte.
 */
class SiteOfferResource extends Resource
{
    use FrenchTitles;

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $navigationLabel = 'Site public : offres';

    protected static ?int $navigationSort = 25;

    protected static ?string $slug = 'site-offres';

    protected static ?string $model = SiteOffer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?string $modelLabel = 'offre du moment';

    protected static ?string $pluralModelLabel = 'offres du moment';

    protected static ?string $recordTitleAttribute = 'title';

    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->label('Titre')->required()->maxLength(120)->columnSpanFull(),
            Textarea::make('text')->label('Texte')->required()->rows(4)->maxLength(1000)->columnSpanFull()
                ->helperText('Une offre ne change aucun tarif (D124) : pour une remise réelle, modifiez d\'abord la grille tarifaire.'),
            DatePicker::make('starts_on')->label('Du (inclus)')->required(),
            DatePicker::make('ends_on')->label('Au (inclus)')->required()->afterOrEqual('starts_on')
                ->helperText('L\'offre quitte le site d\'elle-même le lendemain.'),
            SiteImageField::make('image_path')->columnSpanFull(),
            TextInput::make('sort_order')->label('Ordre d\'affichage')->integer()->default(0)->minValue(-1000)->maxValue(1000),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_on', 'desc')
            ->columns([
                TextColumn::make('title')->label('Titre')->wrap(),
                StatusColumn::make('status')->label('État')
                    ->state(fn (SiteOffer $record): SiteOfferStatus => $record->statusOn(CarbonImmutable::today())),
                TextColumn::make('starts_on')->label('Du')->date('d/m/Y')->sortable(),
                TextColumn::make('ends_on')->label('Au')->date('d/m/Y')->sortable(),
            ])
            ->recordActions([
                Action::make('preview')->label('Aperçu')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->url(fn (SiteOffer $record): string => route('filament.admin.site.preview.offer', ['offer' => $record->id]), shouldOpenInNewTab: true),
                Action::make('togglePublished')
                    ->label(fn (SiteOffer $record): string => $record->is_published ? 'Retirer du site' : 'Publier')
                    ->requiresConfirmation()
                    ->action(fn (SiteOffer $record): SiteOffer => self::attempt(
                        fn (User $actor): SiteOffer => app(SaveSiteOffer::class)->setPublished($record, ! $record->is_published, $actor),
                    )),
                EditAction::make()
                    ->modalDescription(fn (SiteOffer $record): ?string => $record->is_published ? 'Offre publiée : vos modifications changent le site dès l\'enregistrement.' : null)
                    ->using(fn (SiteOffer $record, array $data): SiteOffer => self::save($record, $data)),
            ])
            ->emptyStateHeading('Aucune offre')
            ->toolbarActions([]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function save(?SiteOffer $offer, array $data): SiteOffer
    {
        return self::attempt(fn (User $actor): SiteOffer => app(SaveSiteOffer::class)->handle($offer, $data, $actor));
    }

    /**
     * @param  callable(User): SiteOffer  $operation
     */
    private static function attempt(callable $operation): SiteOffer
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
            'index' => ManageSiteOffers::route('/'),
        ];
    }
}
