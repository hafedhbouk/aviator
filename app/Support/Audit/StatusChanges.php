<?php

declare(strict_types=1);

namespace App\Support\Audit;

use BackedEnum;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * Dates de passage d'un attribut audité (AuditsChanges) à chacune de ses valeurs, lues dans le
 * journal d'audit, comme l'historique du contrat (ContractCards::history). Sert à dater les
 * étapes des frises (lot C1) sans colonne de date par statut.
 *
 * Seule la date sort d'ici, jamais le contenu du journal. Une entrée purgée (Q77) laisse
 * l'étape sans date.
 */
final class StatusChanges
{
    /**
     * Première date à laquelle l'attribut a pris chaque valeur.
     *
     * @return array<string, CarbonImmutable> valeur => date
     */
    public function firstReached(Model $subject, string $attribute = 'status'): array
    {
        $reached = [];
        $activities = Activity::query()
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->orderBy('id')
            ->get();

        foreach ($activities as $activity) {
            $attributes = (array) $activity->properties->get('attributes', []);

            if (! array_key_exists($attribute, $attributes) || $activity->created_at === null) {
                continue;
            }

            $value = $attributes[$attribute];
            $key = $value instanceof BackedEnum ? (string) $value->value : (string) $value;
            $reached[$key] ??= CarbonImmutable::instance($activity->created_at);
        }

        return $reached;
    }
}
