<?php

use App\Notifications\AviatorNotification;
use App\Notifications\Client\AccountCodeNotification;
use App\Notifications\Client\ClientNotification;
use App\Notifications\Client\ExistingAccountNotification;
use App\Notifications\Client\RentalNoticeNotification;
use App\Notifications\Client\ReservationUpdateNotification;
use App\Notifications\DailyReservationsNotification;
use App\Notifications\TestPushNotification;
use Illuminate\Support\Facades\File;

/*
 * Phase 9, lot L10 (D86, J-14, RG-20) : le texte d'un push traverse un service étranger
 * (Google, Apple, Mozilla) ; chiffré, il doit en plus rester générique. Chaque classe de
 * notification d'app/Notifications est lue : textes du push non vides, sans montant, sans
 * immatriculation, sans variable ; aucun envoi au centre de notifications en dehors de ces
 * classes.
 */

/**
 * @return list<class-string<AviatorNotification>>
 */
function notificationClasses(): array
{
    $classes = [];
    foreach (File::files(app_path('Notifications')) as $file) {
        $class = 'App\\Notifications\\'.$file->getFilenameWithoutExtension();
        if (is_subclass_of($class, AviatorNotification::class) && ! (new ReflectionClass($class))->isAbstract()) {
            $classes[] = $class;
        }
    }

    return $classes;
}

/** Textes interdits dans un push : montant, immatriculation, variable non résolue. */
function sensitivePushText(string $text): ?string
{
    return match (true) {
        preg_match('/\d[\d\s\x{202F}.,]*\s*(DT|TND|dinars?)\b/iu', $text) === 1 => 'montant',
        preg_match('/\d{1,3}\s*(TU|RS|تونس)\s*\d{1,4}/u', $text) === 1 => 'immatriculation',
        preg_match('/[{}$%]/', $text) === 1 => 'variable',
        default => null,
    };
}

it('donne à chaque notification un texte de push générique défini dans sa classe', function (): void {
    $classes = notificationClasses();

    expect($classes)->toContain(DailyReservationsNotification::class)->and(count($classes))->toBeGreaterThanOrEqual(7);

    foreach ([...$classes, TestPushNotification::class] as $class) {
        $title = $class === TestPushNotification::class ? $class::TITLE : $class::PUSH_TITLE;
        $body = $class === TestPushNotification::class ? $class::BODY : $class::PUSH_BODY;

        expect($title)->not->toBe('', "{$class} : titre du push vide")
            ->and($body)->not->toBe('', "{$class} : texte du push vide")
            ->and(sensitivePushText($title))->toBeNull("{$class} : titre du push")
            ->and(sensitivePushText($body))->toBeNull("{$class} : texte du push");
    }
});

it('ne laisse que la notification du jour ajouter un nombre au texte du push', function (): void {
    foreach (notificationClasses() as $class) {
        $declares = (new ReflectionMethod($class, 'pushBody'))->getDeclaringClass()->getName();
        expect($declares === AviatorNotification::class || $class === DailyReservationsNotification::class)->toBeTrue("{$class} redéfinit pushBody()");
    }

    expect((new DailyReservationsNotification(3, 2))->pushBody())->toBe('Mouvements prévus aujourd\'hui : 5.');
});

it('n’envoie au centre de notifications que par les classes de notification', function (): void {
    $offenders = collect(File::allFiles(app_path()))
        ->filter(fn (SplFileInfo $file): bool => str_contains((string) file_get_contents($file->getPathname()), '->sendToDatabase('))
        ->map(fn (SplFileInfo $file): string => str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname()))
        ->values()->all();

    expect($offenders)->toBe([]);
});

/*
 * Phase 11, lot L15 (L-20, D120) : notifications au client. Chaque classe d'app/Notifications/Client
 * qui écrit au centre de notifications hérite de ClientNotification (push possible) et ses
 * textes restent génériques ; seules les deux notifications de sécurité du compte partent
 * par e-mail.
 */
it('donne à chaque notification au client des textes génériques, push compris', function (): void {
    $push = [];
    $mail = [];

    foreach (File::files(app_path('Notifications/Client')) as $file) {
        $class = 'App\\Notifications\\Client\\'.$file->getFilenameWithoutExtension();

        if ((new ReflectionClass($class))->isAbstract()) {
            continue;
        }

        if (is_subclass_of($class, ClientNotification::class)) {
            $push[] = $class;

            expect($class::TEXTS)->not->toBe([], "{$class} : aucun texte");

            foreach ($class::TEXTS as $event => [$title, $body]) {
                expect($title)->not->toBe('', "{$class} {$event} : titre vide")
                    ->and($body)->not->toBe('', "{$class} {$event} : texte vide")
                    ->and(sensitivePushText($title))->toBeNull("{$class} {$event} : titre")
                    ->and(sensitivePushText($body))->toBeNull("{$class} {$event} : texte");
            }
        } else {
            $mail[] = $class;
        }
    }

    expect($push)->toContain(RentalNoticeNotification::class, ReservationUpdateNotification::class)
        ->and($mail)->toEqualCanonicalizing([AccountCodeNotification::class, ExistingAccountNotification::class]);
});
