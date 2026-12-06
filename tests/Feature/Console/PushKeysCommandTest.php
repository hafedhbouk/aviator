<?php

use App\Support\Environment\CheckResult;
use App\Support\Environment\CheckStatus;
use App\Support\Environment\EnvironmentChecker;
use Minishlink\WebPush\VAPID;

/*
 * Phase 9, lot L0 : clés VAPID (D86). Création en PHP, jamais écrites hors du poste local ;
 * contrôle de leur présence et de leur format par aviator:check-environment.
 */

it('affiche une paire de clés VAPID valide à copier dans shared/.env', function () {
    $this->artisan('aviator:push:keys')
        ->expectsOutputToContain('VAPID_PUBLIC_KEY=')
        ->expectsOutputToContain('VAPID_PRIVATE_KEY=')
        ->assertSuccessful();
});

it('refuse d\'écrire les clés hors du poste local', function () {
    $env = app()->environmentFilePath();
    $before = is_file($env) ? hash_file('sha256', $env) : null;

    $this->artisan('aviator:push:keys --write-local')->assertFailed();

    expect(is_file($env) ? hash_file('sha256', $env) : null)->toBe($before);
});

it('contrôle la présence et le format des clés VAPID', function () {
    $find = function (): CheckResult {
        $results = (fn () => $this->keys())->call(app(EnvironmentChecker::class));

        return collect($results)->first(fn (CheckResult $result): bool => str_starts_with($result->check, 'Clés VAPID'));
    };

    config(['webpush.vapid.public_key' => null, 'webpush.vapid.private_key' => null]);
    expect($find()->status)->toBe(CheckStatus::Warning);

    config(['webpush.vapid.public_key' => 'abc', 'webpush.vapid.private_key' => 'def']);
    expect($find()->status)->toBe(CheckStatus::Error);

    $keys = VAPID::createVapidKeys();
    config(['webpush.vapid.public_key' => $keys['publicKey'], 'webpush.vapid.private_key' => $keys['privateKey']]);
    expect($find()->status)->toBe(CheckStatus::Ok)
        ->and($find()->finding)->not->toContain($keys['privateKey']);
});
