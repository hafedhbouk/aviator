<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Accounts;

use App\Enums\CustomerAccountStatus;
use App\Enums\CustomerCodePurpose;
use App\Models\CustomerAccount;
use App\Notifications\Client\AccountCodeNotification;
use App\Notifications\Client\ExistingAccountNotification;
use App\Support\Audit\RecordAuthenticationEvents;
use Illuminate\Auth\Events\Failed;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

use function Illuminate\Support\defer;

/**
 * Comptes de l'espace client (L-01, lot L2) : inscription, vérification de l'e-mail,
 * connexion, mot de passe oublié, changement de mot de passe.
 *
 * Aucune réponse ne révèle qu'un compte existe (D112) :
 * - inscription avec une adresse déjà inscrite : même suite à l'écran, courriel au titulaire ;
 * - inscription par téléphone : les numéros ne sont pas uniques (aucun SMS pour les vérifier,
 *   D113) ; la connexion par téléphone essaie le mot de passe sur chaque compte du numéro ;
 * - connexion et mot de passe oublié : même message, que le compte existe ou non.
 *
 * Verrouillage : après `aviator.client.lockout_attempts` échecs sur un même identifiant,
 * connexion refusée pendant `aviator.client.lockout_minutes`, même avec le bon mot de passe.
 */
final class CustomerAccounts
{
    public function __construct(
        private readonly AccountCodes $codes,
        private readonly RecordAuthenticationEvents $securityLog,
    ) {}

    public function registerWithEmail(string $name, string $email, string $password, ?int $referredBy = null): PendingRegistration
    {
        $email = self::normalizeEmail($email);
        // Haché avant toute lecture : même durée, que l'adresse soit inscrite ou non.
        $pending = new PendingRegistration($email, trim($name), Hash::make($password), $referredBy);
        $existing = CustomerAccount::query()->where('email', $email)->first();

        if ($existing !== null) {
            $this->noticeExisting($existing);

            return $pending;
        }

        try {
            $account = new CustomerAccount([
                'name' => $pending->name,
                'email' => $email,
                'password' => $pending->passwordHash,
                'terms_accepted_at' => now(),
            ]);
            // Parrainage (L-22) : compte arrivé par le lien d'un client.
            $account->forceFill(['referred_by_account_id' => $referredBy]);
            $account->save();
        } catch (UniqueConstraintViolationException) {
            // Inscription simultanée avec la même adresse : traitée comme une adresse inscrite.
            $existing = CustomerAccount::query()->where('email', $email)->first();
            if ($existing !== null) {
                $this->noticeExisting($existing);
            }

            return $pending;
        }

        $this->sendCode($account, CustomerCodePurpose::EmailVerification);

        return $pending;
    }

    /**
     * Inscription par téléphone (D113) : compte créé et ouvert tout de suite ; le numéro sera
     * confirmé par l'agence au premier passage (Q117).
     */
    public function registerWithPhone(string $name, string $phone, string $password, ?int $referredBy = null): CustomerAccount
    {
        $account = new CustomerAccount([
            'name' => trim($name),
            'phone' => $phone,
            'password' => $password,
            'terms_accepted_at' => now(),
        ]);
        $account->forceFill(['referred_by_account_id' => $referredBy]);
        $account->save();

        return $account;
    }

    /**
     * Vérifie l'adresse avec le code reçu ; renvoie le compte vérifié, ou null (code erroné,
     * expiré, déjà utilisé, trop d'essais, ou adresse inconnue : même réponse).
     *
     * `$pending` : inscription saisie dans cette session. Le compte confirmé en prend le nom et
     * le mot de passe : un tiers a pu inscrire l'adresse avant son titulaire.
     */
    public function verifyEmail(string $email, string $code, ?PendingRegistration $pending = null): ?CustomerAccount
    {
        $account = $this->unverifiedAccount($email);

        if ($account === null || ! $this->codes->consume($account, CustomerCodePurpose::EmailVerification, $code)) {
            return null;
        }

        $account->forceFill(['email_verified_at' => now()] + ($pending === null ? [] : [
            'name' => $pending->name,
            'password' => $pending->passwordHash,
            'referred_by_account_id' => $pending->referredBy,
            'remember_token' => Str::random(60),
        ]))->save();

        return $account;
    }

    public function resendVerification(string $email): void
    {
        $account = $this->unverifiedAccount($email);

        if ($account !== null) {
            $this->sendCode($account, CustomerCodePurpose::EmailVerification);
        }
    }

    /**
     * @param  string  $login  adresse e-mail ou numéro de téléphone
     */
    public function attemptLogin(string $login, string $password): LoginOutcome
    {
        $lockKey = self::lockKey($login);
        $maxAttempts = (int) config('aviator.client.lockout_attempts');

        if (RateLimiter::tooManyAttempts($lockKey, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($lockKey);
            $this->securityLog->throttled($login, $seconds);

            return LoginOutcome::lockedOut($seconds);
        }

        $account = $this->accountMatching($login, $password);

        if ($account === null || ! $account->isActive()) {
            RateLimiter::hit($lockKey, (int) config('aviator.client.lockout_minutes') * 60);
            event(new Failed('customer', $account, ['email' => $login]));

            return LoginOutcome::failed();
        }

        RateLimiter::clear($lockKey);

        if ($account->email !== null && $account->email_verified_at === null) {
            $this->sendCode($account, CustomerCodePurpose::EmailVerification);

            return LoginOutcome::needsVerification($account);
        }

        $account->forceFill(['last_login_at' => now()])->save();

        return LoginOutcome::success($account);
    }

    /** Mot de passe oublié : code envoyé si l'adresse appartient à un compte ouvert et vérifié. */
    public function requestPasswordReset(string $email): void
    {
        $account = CustomerAccount::query()
            ->where('email', self::normalizeEmail($email))
            ->where('status', CustomerAccountStatus::Active)
            ->whereNotNull('email_verified_at')
            ->first();

        if ($account !== null) {
            $this->sendCode($account, CustomerCodePurpose::PasswordReset);
        }
    }

    public function resetPassword(string $email, string $code, string $password): bool
    {
        $account = CustomerAccount::query()
            ->where('email', self::normalizeEmail($email))
            ->where('status', CustomerAccountStatus::Active)
            ->first();

        if ($account === null || ! $this->codes->consume($account, CustomerCodePurpose::PasswordReset, $code)) {
            return false;
        }

        $this->changePassword($account, $password);
        RateLimiter::clear(self::lockKey($email));

        return true;
    }

    /** Nouveau mot de passe ; le jeton « rester connecté » des autres appareils est annulé. */
    public function changePassword(CustomerAccount $account, string $password): void
    {
        $account->forceFill([
            'password' => $password,
            'remember_token' => Str::random(60),
        ])->save();
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private static function lockKey(string $login): string
    {
        $identifier = str_contains($login, '@') ? self::normalizeEmail($login) : (PhoneNumber::normalize($login) ?? trim($login));

        return 'client-login-lock:'.sha1($identifier);
    }

    private function accountMatching(string $login, string $password): ?CustomerAccount
    {
        if (str_contains($login, '@')) {
            $candidates = CustomerAccount::query()->where('email', self::normalizeEmail($login))->get();
        } else {
            $phone = PhoneNumber::normalize($login);
            $candidates = $phone === null
                ? collect()
                : CustomerAccount::query()->where('phone', $phone)->whereNull('email')->orderBy('id')->get();
        }

        foreach ($candidates as $candidate) {
            if (Hash::check($password, (string) $candidate->getAuthPassword())) {
                return $candidate;
            }
        }

        if ($candidates->isEmpty()) {
            // Même durée de réponse qu'un compte existant : un calcul de mot de passe à vide.
            Hash::check($password, self::dummyHash());
        }

        return null;
    }

    private function unverifiedAccount(string $email): ?CustomerAccount
    {
        return CustomerAccount::query()
            ->where('email', self::normalizeEmail($email))
            ->where('status', CustomerAccountStatus::Active)
            ->whereNull('email_verified_at')
            ->first();
    }

    /**
     * Adresse déjà inscrite : compte pas encore vérifié, nouveau code (la saisie n'est reprise
     * qu'avec ce code, par verifyEmail) ; compte vérifié, courriel « vous avez déjà un compte ».
     */
    private function noticeExisting(CustomerAccount $account): void
    {
        if (! $account->isActive()) {
            return;
        }

        if ($account->email_verified_at === null) {
            $this->sendCode($account, CustomerCodePurpose::EmailVerification);

            return;
        }

        if ($this->mayEmail($account, 'existing')) {
            defer(fn () => $account->notify(new ExistingAccountNotification), always: true);
        }
    }

    /**
     * Envoi après la réponse : sa durée ne dit pas si l'adresse appartient à un compte (D112).
     * Au-delà de la limite, aucun nouveau code : le dernier envoyé reste valable.
     */
    private function sendCode(CustomerAccount $account, CustomerCodePurpose $purpose): void
    {
        if (! $this->mayEmail($account, $purpose->value)) {
            return;
        }

        $code = $this->codes->issue($account, $purpose);
        defer(fn () => $account->notify(new AccountCodeNotification($purpose, $code)), always: true);
    }

    /**
     * Courriels de sécurité par compte et par heure (`aviator.client.emails_per_hour`), quelle que
     * soit l'adresse IP : ni boîte inondée, ni essais de codes sans fin (5 par code).
     */
    private function mayEmail(CustomerAccount $account, string $kind): bool
    {
        $key = "client-email:{$kind}:{$account->id}";

        if (RateLimiter::tooManyAttempts($key, (int) config('aviator.client.emails_per_hour'))) {
            return false;
        }

        RateLimiter::hit($key, 3600);

        return true;
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(Str::random(32));
    }
}
