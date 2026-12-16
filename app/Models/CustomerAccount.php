<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CustomerAccountStatus;
use App\Enums\CustomerLinkStatus;
use Database\Factories\CustomerAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use NotificationChannels\WebPush\HasPushSubscriptions;

/**
 * Compte de l'espace client (lot 2, D109) : garde « customer », séparée des utilisateurs
 * du back-office ; aucun rôle, aucune permission. Le client ne lit que les documents de
 * la fiche rattachée (`customer_id`), par la portée de App\Domain\CustomerPortal (D110).
 *
 * L'identifiant public est l'ULID ; l'identifiant numérique n'apparaît jamais dans une adresse.
 *
 * @property int $id
 * @property string $ulid
 * @property int|null $customer_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $last_login_at
 * @property CustomerAccountStatus $status
 * @property CustomerLinkStatus $link_status
 * @property list<string>|null $notification_preferences types de notification coupés (L-20)
 * @property Carbon|null $deletion_requested_at demande de suppression du client (L-05, D119)
 * @property Carbon|null $data_erased_at données effacées par le super admin (L-05, D119)
 * @property string|null $referral_code code du lien de parrainage (L-22)
 * @property int|null $referred_by_account_id compte parrain (L-22, K-13)
 */
#[Fillable(['name', 'email', 'phone', 'password', 'terms_accepted_at', 'marketing_consent_at'])]
#[Hidden(['password', 'remember_token', 'link_document_hash'])]
class CustomerAccount extends Authenticatable
{
    /** @use HasFactory<CustomerAccountFactory> */
    use HasFactory, HasUlids, Notifiable;

    // Appareils abonnés aux notifications push de l'espace client (L-20, D120).
    use HasPushSubscriptions;

    /**
     * Valeurs par défaut en mémoire, identiques à celles de la table : un compte tout juste
     * créé est ouvert, sans rattachement, avant même d'être relu.
     *
     * @var array<string, string>
     */
    protected $attributes = [
        'status' => 'active',
        'link_status' => 'none',
    ];

    /**
     * La clé primaire reste numérique : seule la colonne « ulid » reçoit un ULID.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => CustomerAccountStatus::class,
            'link_status' => CustomerLinkStatus::class,
            'terms_accepted_at' => 'datetime',
            'marketing_consent_at' => 'datetime',
            'last_login_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'data_erased_at' => 'datetime',
            'notification_preferences' => 'array',
        ];
    }

    /**
     * Fiche client rattachée (vide tant que le compte n'est pas rattaché).
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function isActive(): bool
    {
        return $this->status === CustomerAccountStatus::Active;
    }
}
