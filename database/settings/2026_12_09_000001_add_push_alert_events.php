<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Deux événements d'alerte ajoutés par la phase 9 (lot L10, D88) et réglables dans
 * Paramétrage › Notifications (A-09) : récapitulatif des départs et retours du jour, alerte
 * de recommandation sur une réservation à venir. Actifs par défaut, pour les utilisateurs
 * d'agence (J-12). Un réglage déjà présent n'est pas modifié.
 */
return new class extends SettingsMigration
{
    private const EVENTS = ['daily_reservations', 'recommendation_alert'];

    public function up(): void
    {
        $this->migrator->update('notifications.alerts', function (mixed $alerts): array {
            $alerts = self::toArray($alerts);

            foreach (self::EVENTS as $event) {
                $alerts[$event] ??= ['enabled' => true, 'days_before' => null, 'recipients' => ['agency_user']];
            }

            return $alerts;
        });
    }

    public function down(): void
    {
        $this->migrator->update('notifications.alerts', fn (mixed $alerts): array => array_diff_key(self::toArray($alerts), array_flip(self::EVENTS)));
    }

    /**
     * Valeur stockée en JSON, relue en objet par le migrateur.
     *
     * @return array<string, mixed>
     */
    private static function toArray(mixed $alerts): array
    {
        return (array) json_decode((string) json_encode($alerts), true);
    }
};
