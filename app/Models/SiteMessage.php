<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ContactSubject;
use App\Support\Agency\BelongsToAgency;
use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Message d'un visiteur du site public (D128, lot S5), pour l'agence choisie (AgencyScope).
 * Aucun lien avec une fiche client : un visiteur n'est pas un client. Écrit par
 * App\Domain\Site\VisitorMessages, traité par App\Domain\Crm\Actions\HandleSiteMessage,
 * supprimé par App\Domain\Site\SiteMessagePurge.
 *
 * @property int $id
 * @property int $agency_id
 * @property ContactSubject|null $subject
 * @property string $name
 * @property string|null $phone
 * @property string|null $email
 * @property string $body
 * @property CarbonImmutable|null $handled_at
 * @property int|null $handled_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Agency $agency
 * @property-read User|null $handler
 */
#[Fillable(['agency_id', 'subject', 'name', 'phone', 'email', 'body', 'handled_at', 'handled_by'])]
class SiteMessage extends Model
{
    use AuditsChanges;
    use BelongsToAgency;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subject' => ContactSubject::class,
            'handled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * Identité et texte du visiteur jamais recopiés dans le journal d'audit (RG-20).
     *
     * @return list<string>
     */
    public function sensitiveAuditAttributes(): array
    {
        return ['name', 'phone', 'email', 'body'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
