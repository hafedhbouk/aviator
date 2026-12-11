<?php

use App\Models\PushSubscription;

/*
 * Notifications push (J-12, D86) : configuration de laravel-notification-channels/webpush.
 * Clés VAPID propres à chaque environnement, dans .env (aviator:push:keys,
 * docs/gestion_des_cles.md). Aucune clé dans le code ni dans Git.
 */
return [

    'vapid' => [
        // Contact transmis aux services de push ; à défaut, l'adresse de l'application.
        'subject' => env('VAPID_SUBJECT'),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'pem_file' => null,
    ],

    'model' => PushSubscription::class,

    'table_name' => 'push_subscriptions',

    'database_connection' => env('DB_CONNECTION', 'mariadb'),

    // Délai court : un service de push lent ne doit pas bloquer la file (mutualisé, D15).
    'client_options' => ['connect_timeout' => 5],

    'automatic_padding' => true,

];
