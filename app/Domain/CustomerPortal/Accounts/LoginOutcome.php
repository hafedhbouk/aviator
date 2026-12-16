<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Accounts;

use App\Models\CustomerAccount;

/**
 * Issue d'une tentative de connexion à l'espace client.
 */
final class LoginOutcome
{
    private function __construct(
        public readonly ?CustomerAccount $account,
        public readonly bool $needsVerification,
        public readonly int $lockedForSeconds,
    ) {}

    public static function success(CustomerAccount $account): self
    {
        return new self($account, false, 0);
    }

    /** Mot de passe juste, adresse e-mail pas encore vérifiée : un code vient d'être envoyé. */
    public static function needsVerification(CustomerAccount $account): self
    {
        return new self($account, true, 0);
    }

    public static function failed(): self
    {
        return new self(null, false, 0);
    }

    public static function lockedOut(int $seconds): self
    {
        return new self(null, false, max(1, $seconds));
    }

    public function succeeded(): bool
    {
        return $this->account !== null && ! $this->needsVerification;
    }

    public function isLockedOut(): bool
    {
        return $this->lockedForSeconds > 0;
    }
}
