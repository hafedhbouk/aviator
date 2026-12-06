<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Préférence push d'un utilisateur pour un type d'alerte (J-13, D87). Sans ligne, le type
 * est activé. Le centre de notifications reçoit toujours tout.
 *
 * @property int $id
 * @property int $user_id
 * @property string $type
 * @property bool $enabled
 */
class NotificationPreference extends Model
{
    protected $fillable = ['user_id', 'type', 'enabled'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
