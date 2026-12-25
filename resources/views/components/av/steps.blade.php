{{-- x-av.steps (complément « Évolutions du parc », lot C1) : frise d'étapes d'un dossier, sur le modèle de la barre
     d'étapes de l'assistant (docs/ui/02-composants.md §3) : pastille ✓ lagon = faite, marine = en cours, blanche bordée
     = à venir ; filet lagon entre étapes franchies. Une étape sautée est marquée « sans objet ». Une fin alternative
     (refus, annulation) se termine par le badge de l'état final.
     Props : progress (App\Support\Ui\Progress, préparé par le domaine), label (nom de la liste pour les lecteurs
     d'écran). Jamais la couleur seule : glyphe ou numéro, texte « en cours » / « sans objet », aria-current. --}}
@props(['progress', 'label'])
@php
    /** @var \App\Support\Ui\Progress $progress */
    $steps = $progress->steps;
@endphp
<ol aria-label="{{ $label }}" {{ $attributes->class('av-steps flex flex-col gap-3 md:flex-row md:gap-0') }}>
    @foreach ($steps as $step)
        @php
            $state = $step->state;
            $caption = array_values(array_filter([
                $state === \App\Support\Ui\StepState::Skipped ? $state->label() : null,
                $step->note,
                $step->at !== null ? \App\Support\Ui\Format::date($step->at) : null,
                $state === \App\Support\Ui\StepState::Current && $step->note === null && $step->at === null ? $state->label() : null,
            ]));
        @endphp
        <li @if ($state === \App\Support\Ui\StepState::Current) aria-current="step" @endif
            class="relative flex items-center gap-3 md:flex-1 md:flex-col md:gap-1 md:text-center">
            @unless ($loop->first)
                <span aria-hidden="true" @class([
                    'absolute top-3.5 right-1/2 hidden h-0.5 w-full md:block',
                    'bg-lagon' => $state->isPassed(),
                    'bg-line' => ! $state->isPassed(),
                ])></span>
            @endunless
            <span aria-hidden="true" @class([
                'relative grid size-7 shrink-0 place-items-center rounded-pill text-caption font-bold tabular',
                'bg-lagon text-surface' => $state === \App\Support\Ui\StepState::Done,
                'bg-marine text-surface ring-4 ring-marine-50' => $state === \App\Support\Ui\StepState::Current,
                'border border-line-strong bg-surface text-muted' => $state === \App\Support\Ui\StepState::Todo,
                'border border-dashed border-line-strong bg-bg text-muted' => $state === \App\Support\Ui\StepState::Skipped,
            ])>{{ match ($state) {
                \App\Support\Ui\StepState::Done => '✓',
                \App\Support\Ui\StepState::Skipped => '–',
                default => $loop->iteration,
            } }}</span>
            <span class="flex min-w-0 flex-col">
                <span @class([
                    'text-label font-semibold',
                    'text-ink' => in_array($state, [\App\Support\Ui\StepState::Done, \App\Support\Ui\StepState::Current], true),
                    'text-muted' => ! in_array($state, [\App\Support\Ui\StepState::Done, \App\Support\Ui\StepState::Current], true),
                ])>{{ $step->label }}<span class="sr-only"> : étape {{ $state->label() }}</span></span>
                @if ($caption !== [])
                    <span class="text-caption text-muted tabular">{{ implode(' · ', $caption) }}</span>
                @endif
            </span>
        </li>
    @endforeach
    @if ($progress->ending !== null)
        <li class="relative flex items-center gap-3 md:flex-1 md:flex-col md:gap-1 md:text-center">
            @if ($steps !== [])
                <span aria-hidden="true" class="absolute top-3.5 right-1/2 hidden h-0.5 w-full bg-line md:block"></span>
            @endif
            <span class="relative flex h-7 items-center bg-surface">
                <x-av.badge :status="$progress->ending" />
            </span>
            @if ($progress->endedAt !== null)
                <span class="text-caption text-muted tabular">{{ \App\Support\Ui\Format::date($progress->endedAt) }}</span>
            @endif
        </li>
    @endif
</ol>
