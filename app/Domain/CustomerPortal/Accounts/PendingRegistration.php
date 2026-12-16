<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Accounts;

/**
 * Inscription par e-mail en attente du code (L-01, revue L19), gardée dans la session du
 * visiteur qui l'a saisie : le compte confirmé prend le nom et le mot de passe de la personne
 * qui saisit le code reçu, jamais ceux d'un tiers qui aurait inscrit l'adresse avant elle.
 *
 * Le mot de passe n'y figure que haché.
 */
final readonly class PendingRegistration
{
    public function __construct(
        public string $email,
        public string $name,
        public string $passwordHash,
        public ?int $referredBy,
    ) {}

    /**
     * @return array{email: string, name: string, password_hash: string, referred_by: int|null}
     */
    public function toArray(): array
    {
        return ['email' => $this->email, 'name' => $this->name, 'password_hash' => $this->passwordHash, 'referred_by' => $this->referredBy];
    }

    /** Valeur lue en session ; null si elle manque ou vise une autre adresse. */
    public static function fromSession(mixed $stored, string $email): ?self
    {
        if (! is_array($stored)
            || ! is_string($stored['email'] ?? null) || ! is_string($stored['name'] ?? null) || ! is_string($stored['password_hash'] ?? null)
            || $stored['email'] !== $email) {
            return null;
        }

        $referredBy = $stored['referred_by'] ?? null;

        return new self($email, $stored['name'], $stored['password_hash'], is_int($referredBy) ? $referredBy : null);
    }
}
