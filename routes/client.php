<?php

use App\Enums\SitePageKey;
use App\Http\Controllers\Client\AccountController;
use App\Http\Controllers\Client\BillingController;
use App\Http\Controllers\Client\BookingController;
use App\Http\Controllers\Client\DocumentsController;
use App\Http\Controllers\Client\DriversController;
use App\Http\Controllers\Client\ExtensionController;
use App\Http\Controllers\Client\ForgotPasswordController;
use App\Http\Controllers\Client\HomeController;
use App\Http\Controllers\Client\LinkController;
use App\Http\Controllers\Client\LoginController;
use App\Http\Controllers\Client\MessagesController;
use App\Http\Controllers\Client\NotificationsController;
use App\Http\Controllers\Client\PasswordController;
use App\Http\Controllers\Client\PersonalDataController;
use App\Http\Controllers\Client\ProfileController;
use App\Http\Controllers\Client\PublicPagesController;
use App\Http\Controllers\Client\QuoteController;
use App\Http\Controllers\Client\ReferralController;
use App\Http\Controllers\Client\RegisterController;
use App\Http\Controllers\Client\RentalsController;
use App\Http\Controllers\Client\ReservationChangesController;
use App\Http\Controllers\Client\ReviewsController;
use App\Http\Controllers\Client\SearchController;
use App\Http\Controllers\Client\SitemapController;
use App\Http\Controllers\Client\SitePagesController;
use App\Http\Controllers\Client\VerifyEmailController;
use App\Http\Middleware\Client\AuthenticateCustomer;
use App\Http\Middleware\Client\RejectBots;
use App\Support\Client\ClientRateLimits;
use Illuminate\Support\Facades\Route;

/*
 * Espace client (lot 2, D109), chargé par bootstrap/app.php AVANT les routes du back-office :
 * sur son propre domaine, « / » est l'accueil client et non la redirection vers /admin.
 * Sans domaine (poste de développement), les pages sont servies sous /client.
 *
 * Groupe « client » : cookie de session distinct, CSRF, espace fermé (404) tant que
 * online.enabled est faux, limitation des requêtes par adresse IP. Adresses en français
 * (docs/ui/03-navigation.md §4), noms de routes en « client.* ».
 *
 * Formulaires publics (L-01, D111) : contrôle anti-robots (RejectBots) et limitation propre.
 */
$domain = config('aviator.client.domain');

$group = is_string($domain) && $domain !== ''
    ? Route::domain($domain)
    : Route::prefix((string) config('aviator.client.path'));

$group->middleware(['client', 'throttle:'.ClientRateLimits::PAGES])
    ->name('client.')
    ->group(function (): void {
        Route::get('/', HomeController::class)->name('home');

        // Service worker des notifications push (L-20, D120) : public, sans donnée ni cache.
        Route::get('/sw.js', [NotificationsController::class, 'serviceWorker'])->name('service-worker');
        Route::get('/manifest.webmanifest', [NotificationsController::class, 'manifest'])->name('manifest');

        // Recherche et devis (L-07, L-08, lot L7) : publics, en lecture seule.
        Route::get('/vehicules', SearchController::class)->name('results');
        Route::get('/devis', [QuoteController::class, 'show'])->name('quote');

        // Pages publiques (L-23, D121, lot L16) : pied de page des visiteurs.
        Route::get('/agences', [PublicPagesController::class, 'agencies'])->name('agencies');
        Route::get('/conditions', [PublicPagesController::class, 'terms'])->name('terms');
        Route::get('/confidentialite', [PublicPagesController::class, 'privacy'])->name('privacy');
        Route::get('/contact', [PublicPagesController::class, 'contact'])->name('contact');

        // Formulaire des visiteurs (D128, lot S5) : 404 tant que online.site_contact_enabled est faux.
        Route::post('/contact', [PublicPagesController::class, 'send'])
            ->middleware([RejectBots::class, 'throttle:'.ClientRateLimits::CONTACT])->name('contact.store');

        // Site public (D122, lot S3) : 404 tant que online.site_enabled est faux, même espace client ouvert.
        Route::get('/vehicules-de-location', [SitePagesController::class, 'vehicles'])->name('vehicles');
        Route::get('/tarifs', [SitePagesController::class, 'prices'])->name('prices');
        Route::get('/categories/{code}', [SitePagesController::class, 'category'])->where('code', '[A-Za-z0-9_-]{2,16}')->name('category');
        Route::get('/agences/{code}', [SitePagesController::class, 'agency'])->where('code', '[A-Za-z0-9_-]{1,8}')->name('agency');

        // Pages de présentation (D122, lot S4) : 404 tant que la page n'est pas publiée.
        Route::get('/services', [SitePagesController::class, 'page'])->defaults('key', SitePageKey::Services->value)->name('services');
        Route::get('/a-propos', [SitePagesController::class, 'page'])->defaults('key', SitePageKey::About->value)->name('about');
        Route::get('/questions-frequentes', [SitePagesController::class, 'page'])->defaults('key', SitePageKey::Faq->value)->name('faq');
        Route::get('/mentions-legales', [SitePagesController::class, 'page'])->defaults('key', SitePageKey::Legal->value)->name('legal-notice');

        // Plan du site (D130, lot S6) : 404 tant que le site n'est pas indexable.
        Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

        // Lien de parrainage (L-22, lot L18) : code aléatoire, sans donnée personnelle.
        Route::get('/parrainage/{code}', ReferralController::class)->where('code', '[A-Za-z0-9]{1,16}')->name('referral');

        // Compte fermé à la demande du client (L-05, lot L17) : page affichée une fois, après la déconnexion.
        Route::get('/compte-ferme', [PersonalDataController::class, 'closed'])->name('account-closed');

        // Compte (L-01, lot L2).
        Route::get('/connexion', [LoginController::class, 'show'])->name('login');
        Route::post('/connexion', [LoginController::class, 'store'])
            ->middleware([RejectBots::class, 'throttle:'.ClientRateLimits::LOGIN])->name('login.store');

        Route::get('/inscription', [RegisterController::class, 'show'])->name('register');
        Route::post('/inscription', [RegisterController::class, 'store'])
            ->middleware([RejectBots::class, 'throttle:'.ClientRateLimits::REGISTER])->name('register.store');

        Route::get('/verification', [VerifyEmailController::class, 'show'])->name('verification');
        Route::post('/verification', [VerifyEmailController::class, 'verify'])
            ->middleware('throttle:'.ClientRateLimits::FORMS)->name('verification.verify');
        Route::post('/verification/renvoyer', [VerifyEmailController::class, 'resend'])
            ->middleware('throttle:'.ClientRateLimits::FORMS)->name('verification.resend');

        Route::get('/mot-de-passe-oublie', [ForgotPasswordController::class, 'show'])->name('password.request');
        Route::post('/mot-de-passe-oublie', [ForgotPasswordController::class, 'send'])
            ->middleware([RejectBots::class, 'throttle:'.ClientRateLimits::FORMS])->name('password.email');
        Route::get('/mot-de-passe-oublie/code', [ForgotPasswordController::class, 'edit'])->name('password.reset');
        Route::post('/mot-de-passe-oublie/code', [ForgotPasswordController::class, 'update'])
            ->middleware('throttle:'.ClientRateLimits::FORMS)->name('password.update');

        Route::middleware(AuthenticateCustomer::class)->group(function (): void {
            Route::get('/compte', AccountController::class)->name('account');
            Route::get('/compte/mot-de-passe', [PasswordController::class, 'edit'])->name('account.password');
            Route::put('/compte/mot-de-passe', [PasswordController::class, 'update'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('account.password.update');
            // Profil (lot L4, L-03) : coordonnées, consentement commercial (K-07), conducteurs par leur ULID.
            Route::get('/compte/coordonnees', [ProfileController::class, 'edit'])->name('account.contact');
            Route::put('/compte/coordonnees', [ProfileController::class, 'update'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('account.contact.update');
            Route::put('/compte/preferences', [ProfileController::class, 'consent'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('account.consent');
            Route::get('/compte/conducteurs/nouveau', [DriversController::class, 'create'])->name('account.drivers.create');
            Route::post('/compte/conducteurs', [DriversController::class, 'store'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('account.drivers.store');
            Route::get('/compte/conducteurs/{driver}', [DriversController::class, 'edit'])->name('account.drivers.edit');
            Route::put('/compte/conducteurs/{driver}', [DriversController::class, 'update'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('account.drivers.update');
            Route::delete('/compte/conducteurs/{driver}', [DriversController::class, 'destroy'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('account.drivers.destroy');
            // Pièces envoyées (lot L5, L-04, D118) : par emplacement (permis, identite), fichier par son ULID.
            Route::get('/compte/pieces/fichier/{document}', [DocumentsController::class, 'file'])->name('account.documents.file');
            Route::get('/compte/pieces/{slot}', [DocumentsController::class, 'edit'])->name('account.documents.edit');
            Route::post('/compte/pieces/{slot}', [DocumentsController::class, 'store'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('account.documents.store');
            // Rattachement à une fiche existante (lot L3, L-02, D112) : C-Connexion, étape 3.
            Route::get('/compte/rattachement', [LinkController::class, 'show'])->name('link');
            Route::post('/compte/rattachement', [LinkController::class, 'store'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('link.store');
            Route::post('/deconnexion', [LoginController::class, 'destroy'])->name('logout');

            // « Réserver » depuis le devis : connexion puis retour au même devis (lot L7),
            // réservation en ligne et écran de fin (lot L8).
            Route::get('/devis/reserver', [QuoteController::class, 'reserve'])->name('quote.reserve');
            Route::post('/devis/reserver', [BookingController::class, 'store'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('booking.store');
            Route::get('/reservation/resultat', [BookingController::class, 'show'])->name('booking-result');

            // Mes locations (lot L10) : documents adressés par l'ULID du contrat (D110).
            Route::get('/compte/locations', [RentalsController::class, 'index'])->name('rentals');
            Route::get('/compte/locations/{rental}/contrat', [RentalsController::class, 'contract'])
                ->name('rentals.contract');
            Route::get('/compte/locations/{rental}/etat-des-lieux-depart', [RentalsController::class, 'departureInspection'])
                ->name('rentals.inspection');
            // Modification et annulation d'une réservation à venir (lot L9, L-11, D116), par son ULID.
            Route::get('/compte/reservations/{reservation}/modifier', [ReservationChangesController::class, 'edit'])->name('reservations.change');
            Route::post('/compte/reservations/{reservation}/modifier', [ReservationChangesController::class, 'update'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('reservations.change.store');
            Route::get('/compte/reservations/{reservation}/annuler', [ReservationChangesController::class, 'confirmCancel'])->name('reservations.cancel');
            Route::post('/compte/reservations/{reservation}/annuler', [ReservationChangesController::class, 'cancel'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('reservations.cancel.store');
            // Demande de prolongation (lot L11, L-15, D116).
            Route::get('/compte/locations/{rental}/prolongation', [ExtensionController::class, 'show'])->name('rentals.extension');
            Route::post('/compte/locations/{rental}/prolongation', [ExtensionController::class, 'store'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('rentals.extension.store');

            // Messages et réclamations (lot L13, L-18) : fils adressés par leur ULID.
            Route::get('/compte/messages', [MessagesController::class, 'index'])->name('messages');
            Route::get('/compte/messages/nouveau', [MessagesController::class, 'create'])->name('messages.create');
            Route::post('/compte/messages', [MessagesController::class, 'store'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('messages.store');
            Route::post('/compte/messages/{thread}/reponse', [MessagesController::class, 'reply'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('messages.reply');

            // Avis après location (lot L14, L-19, D117) : par l'ULID du contrat clôturé.
            Route::get('/compte/locations/{rental}/avis', [ReviewsController::class, 'show'])->name('rentals.review');
            Route::post('/compte/locations/{rental}/avis', [ReviewsController::class, 'store'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('rentals.review.store');

            // Notifications (lot L15, L-20, D120) : centre, préférences, appareil de ce téléphone.
            // Données personnelles (L-05, D119, lot L17) : mot de passe saisi de nouveau à chaque fois.
            Route::get('/compte/donnees', [PersonalDataController::class, 'exportForm'])->name('data');
            Route::post('/compte/donnees', [PersonalDataController::class, 'export'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('data.export');
            Route::get('/compte/suppression', [PersonalDataController::class, 'deletionForm'])->name('deletion');
            Route::post('/compte/suppression', [PersonalDataController::class, 'requestDeletion'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('deletion.store');

            Route::get('/compte/notifications', [NotificationsController::class, 'index'])->name('notifications');
            Route::put('/compte/notifications/preferences', [NotificationsController::class, 'preference'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('notifications.preference');
            Route::post('/compte/notifications/appareil', [NotificationsController::class, 'subscribe'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('notifications.subscribe');
            Route::delete('/compte/notifications/appareil', [NotificationsController::class, 'unsubscribe'])
                ->middleware('throttle:'.ClientRateLimits::FORMS)->name('notifications.unsubscribe');

            // Factures et cautions (lot L12, L-16, L-17) : factures par leur ULID, caution par celui du contrat.
            Route::get('/compte/factures', [BillingController::class, 'index'])->name('invoices');
            Route::get('/compte/factures/{invoice}/pdf', [BillingController::class, 'invoice'])->name('invoices.pdf');
            Route::get('/compte/cautions/{rental}/recu', [BillingController::class, 'depositReceipt'])->name('invoices.deposit-receipt');
            Route::get('/compte/cautions/{rental}/retenues/{movement}', [BillingController::class, 'retentionFile'])->name('invoices.retention-file');
        });
    });
