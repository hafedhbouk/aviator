<?php

declare(strict_types=1);

namespace App\Support\Ui;

use Carbon\CarbonImmutable;

/**
 * Frise d'étapes d'un dossier (x-av.steps, lot C1) : étapes dans l'ordre, puis, pour une fin
 * alternative (transfert refusé ou annulé, amende annulée), l'état final avec sa date.
 *
 * Sans étape en cours désignée par le domaine, la première étape à venir devient l'étape en
 * cours, sauf si le dossier est terminé (fin alternative). Une fin alternative ne garde que les
 * étapes franchies : la frise s'arrête à la dernière étape faite.
 */
final readonly class Progress
{
    /** @var list<ProgressStep> */
    public array $steps;

    /**
     * @param  list<ProgressStep>  $steps
     */
    public function __construct(
        array $steps,
        public ?PresentsStatus $ending = null,
        public ?CarbonImmutable $endedAt = null,
    ) {
        if ($ending !== null) {
            $steps = array_values(array_filter($steps, fn (ProgressStep $step): bool => $step->state->isPassed()));
        } elseif (! in_array(StepState::Current, array_map(fn (ProgressStep $step): StepState => $step->state, $steps), true)) {
            foreach ($steps as $index => $step) {
                if ($step->state === StepState::Todo) {
                    $steps[$index] = $step->withState(StepState::Current);
                    break;
                }
            }
        }

        $this->steps = $steps;
    }

    public function current(): ?ProgressStep
    {
        foreach ($this->steps as $step) {
            if ($step->state === StepState::Current) {
                return $step;
            }
        }

        return null;
    }
}
