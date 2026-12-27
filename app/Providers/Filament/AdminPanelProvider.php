<?php

namespace App\Providers\Filament;

use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Login;
use App\Filament\Auth\ResetPassword;
use App\Filament\Navigation\MainNavigation;
use App\Filament\Pages\DailyMovements;
use App\Filament\Pages\SwitchAgency;
use App\Filament\Support\InitialsAvatarProvider;
use App\Filament\Support\LocalFontProvider;
use App\Http\Controllers\ApprovalFileController;
use App\Http\Controllers\BillingDocumentController;
use App\Http\Controllers\ContractDocumentController;
use App\Http\Controllers\CustomerDocumentFileController;
use App\Http\Controllers\DamageFileDocumentController;
use App\Http\Controllers\ExpenseFileController;
use App\Http\Controllers\ExportFileController;
use App\Http\Controllers\FineFileController;
use App\Http\Controllers\IncidentReportController;
use App\Http\Controllers\IncidentStepFileController;
use App\Http\Controllers\InspectionFileController;
use App\Http\Controllers\MaintenanceFileController;
use App\Http\Controllers\PrintFiscalConfigurationReport;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\SitePreviewController;
use App\Http\Controllers\TransferPhotoController;
use App\Http\Controllers\TransferSignatureController;
use App\Http\Controllers\VehicleDocumentFileController;
use App\Http\Middleware\EnsurePrivilegedTwoFactor;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Ui\DesignTokens;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationBuilder;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('Aviator')
            // Pages d'authentification d'Aviator : règles D19 sur le mot de passe et
            // journalisation des blocages de connexion (app/Filament/Auth).
            ->login(Login::class)
            ->passwordReset(resetAction: ResetPassword::class)
            ->profile(EditProfile::class, isSimple: false)
            // 2FA par application (TOTP) avec codes de récupération. « isRequired » enregistre la
            // page d'activation ; EnsurePrivilegedTwoFactor ne l'impose qu'au super admin et à l'admin (D9).
            ->multiFactorAuthentication(
                [AppAuthentication::make()->recoverable()],
                isRequired: true,
            )
            ->multiFactorAuthenticationRequiredMiddlewareName(EnsurePrivilegedTwoFactor::class)
            // Thème Aviator (docs/ui) : tokens, polices auto-hébergées, logo sur marine-900 (D1).
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->colors(DesignTokens::filamentColors())
            ->font('Inter', provider: LocalFontProvider::class)
            // Avatar dessiné sur place, jamais demandé à un service étranger (D93).
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->brandLogo(fn (): Htmlable => new HtmlString('<img src="'.e(asset('images/aviator/logo-transparent.svg')).'" alt="Aviator Rent Car" class="av-brand-logo">'))
            ->brandLogoHeight('auto')
            ->darkMode(false)
            // Menu par profil (docs/ui/03-navigation.md §2) ; accueil « Aujourd'hui » pour l'agence.
            ->navigation(fn (NavigationBuilder $builder): NavigationBuilder => MainNavigation::build($builder))
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn (): View => view('filament.hooks.topbar-actions'))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View => view('filament.hooks.tabbar'))
            // Application installable et notifications push (J-11, J-12, D85, D86).
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('filament.hooks.pwa-head'))
            ->renderHook(PanelsRenderHook::CONTENT_END, fn (): View => view('filament.hooks.push-device'), scopes: EditProfile::class)
            ->homeUrl(fn (): ?string => auth()->user() instanceof User && auth()->user()->profile() === Role::AgencyUser && DailyMovements::canAccess()
                ? DailyMovements::getUrl()
                : null)
            // Centre de notifications (alertes B-07, B-13, limite de recherches D24) ;
            // le push s'y ajoute en phase 9. Rafraîchi chaque minute (mutualisé).
            // Agence active (Q69, lot L13) : seulement pour un utilisateur d'agence qui a le choix.
            ->userMenuItems([
                'switch-agency' => Action::make('switchAgency')
                    ->label(fn (): string => auth()->user() instanceof User ? SwitchAgency::menuLabel(auth()->user()) : '')
                    ->icon(Heroicon::OutlinedBuildingStorefront)
                    ->url(fn (): string => SwitchAgency::getUrl())
                    ->visible(fn (): bool => SwitchAgency::canAccess()),
            ])
            ->databaseNotifications()
            ->databaseNotificationsPollingInterval('60s')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\Filament\Clusters')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            // Routes hors pages Filament : la 2FA y est imposée explicitement (D9).
            ->authenticatedRoutes(function (): void {
                // Notifications push (J-12, J-13, D86, D87) : appareils de l'utilisateur connecté.
                Route::middleware([EnsurePrivilegedTwoFactor::class, 'throttle:20,1'])->group(function (): void {
                    Route::post('push/abonnements', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
                    Route::delete('push/abonnements', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');
                });
                Route::post('push/essai', [PushSubscriptionController::class, 'test'])
                    ->middleware([EnsurePrivilegedTwoFactor::class, 'throttle:5,1'])
                    ->name('push.test');
                Route::get('fiscal/rapport/imprimer', PrintFiscalConfigurationReport::class)
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('fiscal-report.print');
                // Fichiers privés (D21) : servis après la policy du document propriétaire.
                Route::get('fichiers/vehicules/documents/{document}', VehicleDocumentFileController::class)
                    ->whereNumber('document')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('private-files.vehicle-document');
                Route::get('fichiers/maintenance/{order}/justificatif', MaintenanceFileController::class)
                    ->whereNumber('order')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('private-files.maintenance-order');
                Route::get('fichiers/sinistres/{incident}/constat', IncidentReportController::class)
                    ->whereNumber('incident')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('private-files.incident-report');
                Route::get('fichiers/sinistres/etapes/{step}', IncidentStepFileController::class)
                    ->whereNumber('step')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('private-files.incident-step');
                Route::get('fichiers/amendes/{fine}/avis', FineFileController::class)
                    ->whereNumber('fine')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('private-files.fine');
                Route::get('fichiers/transferts/photos/{photo}', TransferPhotoController::class)
                    ->whereNumber('photo')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('private-files.transfer-photo');
                Route::get('fichiers/transferts/signatures/{signature}', TransferSignatureController::class)
                    ->whereNumber('signature')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('private-files.transfer-signature');
                // Pièces envoyées en ligne (L-04, D118) : par leur ULID, accès de la fiche du client.
                Route::get('fichiers/pieces-en-ligne/{document}', CustomerDocumentFileController::class)
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('private-files.customer-document');
                Route::get('fichiers/depenses/{expense}/justificatif', ExpenseFileController::class)
                    ->whereNumber('expense')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('private-files.expense');
                // Journaux comptables (D75) : lien signé à durée courte, téléchargement journalisé.
                Route::get('fichiers/exports/{file}', ExportFileController::class)
                    ->whereNumber('file')
                    ->middleware([EnsurePrivilegedTwoFactor::class, 'signed'])
                    ->name('private-files.export');
                Route::get('fichiers/etats-des-lieux/photos/{photo}', [InspectionFileController::class, 'photo'])
                    ->whereNumber('photo')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('private-files.inspection-photo');
                Route::get('fichiers/etats-des-lieux/{inspection}/signature', [InspectionFileController::class, 'signature'])
                    ->whereNumber('inspection')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('private-files.inspection-signature');
                Route::get('fichiers/dossiers-de-dommage/pieces/{document}', DamageFileDocumentController::class)
                    ->whereNumber('document')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('private-files.damage-document');
                Route::get('fichiers/approbations/{approval}/justificatif', ApprovalFileController::class)
                    ->whereNumber('approval')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('private-files.approval-file');
                // Aperçu du site public avant publication (D127), après la policy du contenu.
                Route::middleware(EnsurePrivilegedTwoFactor::class)->prefix('site/apercu')->name('site.preview.')->group(function (): void {
                    Route::get('pages/{page}', [SitePreviewController::class, 'page'])->whereNumber('page')->name('page');
                    Route::get('offres/{offer}', [SitePreviewController::class, 'offer'])->whereNumber('offer')->name('offer');
                    Route::get('avis', [SitePreviewController::class, 'testimonials'])->name('testimonials');
                    Route::get('images/{path}', [SitePreviewController::class, 'image'])->where('path', '[A-Za-z0-9/_.\-]+')->name('image');
                });
                // Documents du contrat en PDF (D-10, D43), après la policy du contrat.
                Route::get('documents/contrats/{contract}', [ContractDocumentController::class, 'contract'])
                    ->whereNumber('contract')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('documents.contract');
                Route::get('documents/contrats/{contract}/dossier-photo', [ContractDocumentController::class, 'photoFile'])
                    ->whereNumber('contract')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('documents.photo-file');
                Route::get('documents/etats-des-lieux/{inspection}', [ContractDocumentController::class, 'inspection'])
                    ->whereNumber('inspection')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('documents.inspection');
                Route::get('documents/conditions-generales', [ContractDocumentController::class, 'terms'])
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('documents.terms');
                // Documents de facturation en PDF (E-10, F-03), après la policy du document.
                Route::get('documents/factures/{invoice}', [BillingDocumentController::class, 'invoice'])
                    ->whereNumber('invoice')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('documents.invoice');
                Route::get('documents/cautions/{deposit}', [BillingDocumentController::class, 'deposit'])
                    ->whereNumber('deposit')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('documents.deposit');
                Route::get('documents/cautions/restitutions/{movement}', [BillingDocumentController::class, 'depositRefund'])
                    ->whereNumber('movement')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('documents.deposit-refund');
                Route::get('documents/encaissements/{payment}', [BillingDocumentController::class, 'payment'])
                    ->whereNumber('payment')
                    ->middleware(EnsurePrivilegedTwoFactor::class)
                    ->name('documents.payment');
            });
    }
}
