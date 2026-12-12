<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Accounts;

use App\Enums\CustomerCodePurpose;
use App\Models\CustomerAccount;
use App\Models\CustomerAccountCode;
use Illuminate\Support\Facades\DB;

/**
 * Codes à 6 chiffres de l'espace client (L-01) : vérification de l'e-mail, réinitialisation
 * du mot de passe.
 *
 * - seule une empreinte HMAC (clé de l'application) est conservée ;
 * - un nouveau code annule les précédents du même usage ;
 * - un code expire après `aviator.client.code_ttl_minutes`, sert une seule fois et
 *   n'accepte que `aviator.client.code_max_attempts` essais.
 */
final class AccountCodes
{
    public function issue(CustomerAccount $account, CustomerCodePurpose $purpose): string
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($account, $purpose, $code): void {
            CustomerAccountCode::query()
                ->where('customer_account_id', $account->id)
                ->where('purpose', $purpose)
                ->whereNull('used_at')
                ->delete();

            CustomerAccountCode::query()->create([
                'customer_account_id' => $account->id,
                'purpose' => $purpose,
                'code_hash' => $this->hash($code),
                'expires_at' => now()->addMinutes((int) config('aviator.client.code_ttl_minutes')),
            ]);
        });

        return $code;
    }

    /**
     * Vrai si le code est le dernier émis pour cet usage, non expiré, non utilisé et dans la
     * limite des essais ; il est alors marqué utilisé. Un essai erroné est compté.
     */
    public function consume(CustomerAccount $account, CustomerCodePurpose $purpose, string $code): bool
    {
        return DB::transaction(function () use ($account, $purpose, $code): bool {
            $stored = CustomerAccountCode::query()
                ->where('customer_account_id', $account->id)
                ->where('purpose', $purpose)
                ->whereNull('used_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($stored === null
                || $stored->expires_at->isPast()
                || $stored->attempts >= (int) config('aviator.client.code_max_attempts')) {
                return false;
            }

            if (! hash_equals($stored->code_hash, $this->hash(trim($code)))) {
                $stored->increment('attempts');

                return false;
            }

            $stored->forceFill(['used_at' => now()])->save();

            return true;
        });
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
