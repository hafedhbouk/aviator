<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Referral;

use App\Models\CustomerAccount;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Parrainage (L-22, K-13, lot L18) : lien personnel à partager, porteur d'un code aléatoire
 * (aucune donnée personnelle lisible). Le visiteur qui suit le lien puis crée son compte est
 * inscrit comme parrainé ; le parrain est reporté sur sa fiche quand elle est créée, à sa
 * première réservation (PlaceOnlineReservation). Le parrainage n'est visible qu'au back-office
 * (fiche client, super admin) ; l'espace client ne montre ni parrain ni filleuls.
 *
 * Seul un compte rattaché à une fiche (un client d'Aviator) a un lien.
 */
final class Referrals
{
    public const SESSION_KEY = 'client.referral';

    private const CODE_LENGTH = 12;

    /**
     * Code du lien personnel, créé à la première demande ; null sans fiche ou compte fermé.
     */
    public function codeFor(CustomerAccount $account): ?string
    {
        if ($account->customer_id === null || ! $account->isActive()) {
            return null;
        }

        for ($attempt = 0; $account->referral_code === null && $attempt < 3; $attempt++) {
            try {
                $account->forceFill(['referral_code' => Str::lower(Str::random(self::CODE_LENGTH))])->save();
            } catch (UniqueConstraintViolationException) {
                $account->referral_code = null;
            }
        }

        return $account->referral_code;
    }

    /**
     * Visiteur arrivé par un lien : le compte parrain est retenu dans la session s'il peut
     * parrainer. Un code inconnu ne change rien (même suite, rien n'est révélé).
     */
    public function remember(Session $session, string $code): void
    {
        $referrer = CustomerAccount::query()->where('referral_code', Str::lower($code))->first();

        if ($referrer !== null && $referrer->customer_id !== null && $referrer->isActive()) {
            $session->put(self::SESSION_KEY, $referrer->id);
        }
    }

    /**
     * Compte parrain retenu dans la session, retiré une fois lu.
     */
    public function pull(Session $session): ?int
    {
        $id = $session->pull(self::SESSION_KEY);

        return is_int($id) ? $id : null;
    }

    /**
     * Fiche parrain à inscrire sur la fiche d'un nouveau client (K-13), ou null.
     */
    public static function referrerCustomerId(CustomerAccount $account): ?int
    {
        if ($account->referred_by_account_id === null) {
            return null;
        }

        $referrer = CustomerAccount::query()->find($account->referred_by_account_id);

        return $referrer !== null && $referrer->isActive() && $referrer->customer_id !== $account->customer_id
            ? $referrer->customer_id
            : null;
    }
}
