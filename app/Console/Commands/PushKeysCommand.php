<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

/**
 * Clés VAPID des notifications push (J-12, D86), créées en PHP (aucun `exec`, D14).
 *
 *     php artisan aviator:push:keys                 affiche les trois lignes à ajouter à shared/.env
 *     php artisan aviator:push:keys --write-local   les écrit dans le .env du poste (APP_ENV=local seulement)
 *
 * Changer les clés invalide tous les abonnements : chaque appareil se réabonne à sa
 * prochaine ouverture de l'application (docs/gestion_des_cles.md §3.3).
 */
class PushKeysCommand extends Command
{
    protected $signature = 'aviator:push:keys
        {--write-local : Écrire les clés dans le .env du poste de développement}
        {--force : Remplacer des clés déjà présentes dans le .env du poste}';

    protected $description = 'Crée une paire de clés VAPID pour les notifications push';

    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();
        $lines = [
            'VAPID_PUBLIC_KEY='.$keys['publicKey'],
            'VAPID_PRIVATE_KEY='.$keys['privateKey'],
        ];

        if (! $this->option('write-local')) {
            $this->warn('Clé privée : secret de l\'environnement. Ne la copiez que dans shared/.env, jamais dans Git ni dans un message.');
            $this->line('');
            foreach ($lines as $line) {
                $this->line($line);
            }
            $this->line('VAPID_SUBJECT='.config('app.url'));
            $this->line('');
            $this->info('Les appareils déjà abonnés devront se réabonner (docs/gestion_des_cles.md §3.3).');

            return self::SUCCESS;
        }

        if (! app()->environment('local')) {
            $this->error('Écriture refusée hors du poste local (APP_ENV=local) : ajoutez les clés à shared/.env à la main.');

            return self::FAILURE;
        }

        $path = app()->environmentFilePath();
        $env = is_file($path) ? (string) file_get_contents($path) : '';

        if (preg_match('/^VAPID_PRIVATE_KEY=\S+/m', $env) === 1 && ! $this->option('force')) {
            $this->error('Des clés VAPID existent déjà dans .env : --force pour les remplacer (les abonnements du poste deviendront invalides).');

            return self::FAILURE;
        }

        foreach ($lines as $line) {
            [$name] = explode('=', $line, 2);
            $pattern = '/^'.$name.'=.*$/m';
            $env = preg_match($pattern, $env) === 1
                ? (string) preg_replace($pattern, $line, $env)
                : rtrim($env, "\n")."\n".$line."\n";
        }

        file_put_contents($path, $env);
        $this->info('Clés VAPID écrites dans .env (valeurs non affichées). Videz le cache de configuration si besoin : php artisan config:clear');

        return self::SUCCESS;
    }
}
