<?php

use App\Http\Middleware\SecurityHeaders;
use App\Providers\AppServiceProvider;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

it('envoie les en-têtes de sécurité sur toutes les pages', function () {
    $response = $this->get((string) Filament::getPanel('admin')->getLoginUrl());

    $response->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()')
        ->assertHeaderMissing('X-Powered-By');
});

it('envoie une politique de sécurité du contenu limitée à l\'application (D93)', function () {
    $policy = (string) $this->get((string) Filament::getPanel('admin')->getLoginUrl())->headers->get('Content-Security-Policy');
    $directives = collect(explode(';', $policy))->map(fn (string $d): string => trim($d))
        ->mapWithKeys(fn (string $d): array => [strtok($d, ' ') => trim(substr($d, strlen((string) strtok($d, ' '))))]);

    expect($directives->all())->toMatchArray([
        'default-src' => "'self'",
        'object-src' => "'none'",
        'base-uri' => "'self'",
        'form-action' => "'self'",
        'frame-ancestors' => "'none'",
        'frame-src' => "'none'",
        'connect-src' => "'self'",
        'img-src' => "'self' data: blob:",
        // Limite documentée : exigés par Livewire et Alpine.
        'script-src' => "'self' 'unsafe-inline' 'unsafe-eval'",
    ])
        // Aucune origine étrangère (données en Tunisie, aucune ressource tierce).
        ->and($policy)->not->toContain('http')
        ->and($policy)->not->toContain('*');
});

it('garde la politique plus stricte d\'un fichier servi', function () {
    $response = (new SecurityHeaders)->handle(Request::create('/fichier'), fn () => new Response('x', 200, [
        'Content-Security-Policy' => "default-src 'none'; sandbox",
    ]));

    expect($response->headers->get('Content-Security-Policy'))->toBe("default-src 'none'; sandbox");
});

it('n\'ouvre l\'appareil photo qu\'à l\'écran des états des lieux', function () {
    $middleware = new SecurityHeaders;
    $policyFor = function (?string $routeName) use ($middleware): string {
        $request = Request::create('/admin/test');
        $route = $routeName === null ? null : Route::getRoutes()->getByName($routeName);
        $request->setRouteResolver(fn () => $route);

        return (string) $middleware->handle($request, fn () => new Response('ok'))->headers->get('Permissions-Policy');
    };

    expect(collect(SecurityHeaders::CAMERA_ROUTES)->every(fn (string $name): bool => Route::has($name)))->toBeTrue()
        ->and($policyFor('filament.admin.resources.comptoir.contrats.inspect'))->toStartWith('camera=(self),')
        ->and($policyFor('filament.admin.resources.comptoir.contrats.view'))->toStartWith('camera=(),')
        ->and($policyFor(null))->toStartWith('camera=(),');
});

it('redirige la racine du site vers le back-office, sans page d\'accueil de Laravel', function () {
    $this->get('/')
        ->assertRedirect('/admin')
        ->assertDontSee('Laravel');
});

it('impose HTTPS (HSTS) hors du poste local et des tests', function () {
    app()->detectEnvironment(fn (): string => 'production');

    $this->get((string) Filament::getPanel('admin')->getLoginUrl())
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

it('génère des adresses en https en production', function () {
    app()->detectEnvironment(fn (): string => 'production');
    (new AppServiceProvider(app()))->boot();

    expect(url('/admin'))->toStartWith('https://');

    URL::forceScheme(null);
});

it('marque le cookie de session Secure, HttpOnly et SameSite=Lax en production (D93)', function () {
    config(['session.secure' => null]);
    app()->detectEnvironment(fn (): string => 'production');
    (new AppServiceProvider(app()))->boot();

    // Requête arrivée en http (proxy de l'hébergeur qui termine le HTTPS, par exemple) : le
    // cookie reste Secure quand même.
    $cookie = collect($this->get('http://localhost/admin/login')->headers->getCookies())
        ->first(fn ($cookie): bool => $cookie->getName() === config('session.cookie'));

    expect($cookie)->not->toBeNull()
        ->and($cookie->isSecure())->toBeTrue()
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('lax')
        ->and(config('session.lifetime'))->toBe(120);

    URL::forceScheme(null);
});

// --- Fichiers : aucune exposition automatique, aucun stockage externe (D21) ---

it('n\'expose aucune route automatique de fichiers (storage/{path})', function () {
    $storageRoutes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (Illuminate\Routing\Route $route): bool => str_starts_with($route->uri(), 'storage'))
        ->map(fn (Illuminate\Routing\Route $route): string => implode('|', $route->methods()).' '.$route->uri())
        ->values()
        ->all();

    expect($storageRoutes)->toBe([]);
});

it('garde le disque privé hors du dossier public', function () {
    $privateRoot = str_replace('\\', '/', (string) config('filesystems.disks.private.root'));
    $publicPath = str_replace('\\', '/', public_path());

    expect($privateRoot)->not->toStartWith($publicPath)
        ->and(config('filesystems.disks.private.serve'))->toBeFalse()
        ->and(config('filesystems.disks.local.serve'))->toBeFalse();
});

it('n\'utilise aucun stockage externe (données en Tunisie)', function () {
    // Le disque « s3 » par défaut du framework reste défini (fusion de configuration de
    // Laravel), mais il est inutilisable : aucune clé AWS n'est prévue, et rien n'y fait référence.
    $usedDisks = ['local', 'private', 'public', (string) config('filesystems.default')];

    foreach ($usedDisks as $disk) {
        expect(config("filesystems.disks.{$disk}.driver"))->toBe('local', "Disque {$disk}");
    }

    // Le code de l'application ne fait référence à aucun service externe (S3, SQS, DynamoDB, SES…).
    $references = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        if (preg_match('/[\'"](s3|sqs|dynamodb|ses|postmark|resend)[\'"]|AWS_/i', (string) file_get_contents($file->getPathname())) === 1) {
            $references[] = $file->getFilename();
        }
    }

    expect($references)->toBe([]);

    // Valeurs par défaut des environnements : tout est local ou chez l'hébergeur en Tunisie.
    $example = (string) file_get_contents(base_path('.env.example'));

    expect($example)->not->toContain('AWS_')
        ->and($example)->toContain("FILESYSTEM_DISK=local\n")
        ->and($example)->toContain("CACHE_STORE=database\n")
        ->and($example)->toContain("QUEUE_CONNECTION=database\n")
        ->and($example)->toContain("SESSION_DRIVER=database\n")
        ->and($example)->toMatch('/^MAIL_MAILER=(log|smtp)$/m');
});
