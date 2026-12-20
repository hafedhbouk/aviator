<?php

declare(strict_types=1);

namespace App\Filament\Pages\Settings;

use App\Filament\Clusters\SettingsCluster;
use App\Settings\OnlineSettings;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * Espace client en ligne (module L) : ouverture, réservations en ligne, rappels et textes des
 * pages publiques (L-23, D121, lot L16). Réservé au super admin, comme tous les réglages.
 */
class OnlineSettingsPage extends SettingsPage
{
    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $navigationLabel = 'Espace client';

    protected static ?int $navigationSort = 23;

    protected static ?string $slug = 'reglages/espace-client';

    protected static ?string $title = 'Espace client';

    protected static function settingsClass(): string
    {
        return OnlineSettings::class;
    }

    protected function fields(): array
    {
        $format = 'Une ligne vide sépare deux paragraphes ; un paragraphe commençant par « # » est un titre. Aucun autre format.';

        return [
            Section::make('Ouverture')->schema([
                Toggle::make('enabled')->label('Espace client ouvert au public')
                    ->helperText('Fermé : toutes ses pages répondent « page introuvable ».'),
                Toggle::make('site_enabled')->label('Site public ouvert')
                    ->helperText('Accueil, agences, contact et pages publiées, même si l\'espace client est fermé. Dans ce cas, ni compte ni réservation en ligne : le visiteur voit le téléphone des agences. Contenus : « Site public : pages » et « Site public : offres ».'),
                Toggle::make('site_contact_enabled')->label('Formulaire de contact des visiteurs ouvert')
                    ->helperText('À cocher seulement après la déclaration à l\'INPDP et la publication de la politique de confidentialité. Site public ouvert nécessaire. Les messages arrivent dans « Suivi clients » de l\'agence choisie.'),
                TextInput::make('site_whatsapp')->label('Numéro WhatsApp du site')->tel()->maxLength(20)
                    ->regex('/^\+?[0-9 ]{8,19}$/')->validationMessages(['regex' => 'Chiffres et espaces seulement, avec l\'indicatif si besoin : +216 26 781 781.'])
                    ->helperText('Affiché en bouton sur toutes les pages du site, sur téléphone et dans le pied de page. Vide : pas de bouton WhatsApp.'),
            ]),
            Section::make('Réservations en ligne')->columns(2)->schema([
                Toggle::make('auto_confirm')->label('Confirmer sans l\'agence')->columnSpanFull()
                    ->helperText('Sinon, l\'agence valide chaque demande.'),
                TextInput::make('pending_expiry_hours')->label('Demande en attente expirée après')->required()->integer()->minValue(1)->maxValue(168)->suffix('heures')
                    ->helperText('24 h par défaut, au plus tard l\'heure du départ.'),
                TextInput::make('change_deadline_hours')->label('Modification et annulation en ligne jusqu\'à')->required()->integer()->minValue(0)->maxValue(720)->suffix('heures avant le départ')
                    ->helperText('48 h par défaut ; au-delà, la demande est transmise à l\'agence.'),
                TextInput::make('reminder_hour')->label('Heure des rappels de la veille')->required()->integer()->minValue(0)->maxValue(23)->suffix('h')
                    ->helperText('18 h par défaut.'),
            ]),
            Section::make('Données personnelles')->columns(2)->schema([
                TextInput::make('deletion_due_days')->label('Demande de suppression traitée sous')->required()->integer()->minValue(1)->maxValue(90)->suffix('jours')
                    ->helperText('30 jours par défaut. Échéance affichée au super admin.'),
                TextInput::make('site_message_months')->label('Messages des visiteurs supprimés après')->required()->integer()->minValue(1)->maxValue(60)->suffix('mois')
                    ->helperText('12 mois par défaut, messages traités ou non. Durée annoncée au visiteur sous le formulaire.'),
            ]),
            Section::make('Pages publiques')->schema([
                Textarea::make('terms_text')->label('Conditions de réservation en ligne')->rows(14)->maxLength(30000)->helperText($format),
                Textarea::make('privacy_text')->label('Politique de confidentialité')->rows(14)->maxLength(30000)->helperText($format),
                Toggle::make('public_texts_published')->label('Conditions et politique de confidentialité publiées')
                    ->helperText('À cocher seulement après validation par le conseil juridique. Tant que la case est décochée, les deux pages affichent « Bientôt disponible » et la création de compte reste fermée.'),
                Textarea::make('contact_text')->label('Mot d\'accueil de la page Contact')->rows(4)->maxLength(2000)
                    ->helperText('Facultatif. Affiché au-dessus des coordonnées des agences. '.$format),
            ]),
        ];
    }
}
