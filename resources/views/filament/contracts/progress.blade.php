{{-- Barre des 7 étapes du contrat en brouillon (BO-Contrat-Wizard, x-av.wizard) : pastille ✓ lagon = faite,
     marine = en cours, blanche bordée = à venir ; smartphone : « Étape n sur 7 » et barre de 7 segments.
     Les étapes renvoient aux actions de la fiche (décision C15). --}}
@php
    /** @var \App\Models\Contract $record */
    $record = $getRecord();
    $steps = \App\Filament\Resources\Contracts\ContractProgress::steps($record);
    $currentIndex = collect($steps)->search(fn ($step) => $step['state'] === 'current');
@endphp
@if ($record->status === \App\Enums\ContractStatus::Draft)
    <nav aria-label="Étapes du contrat" class="rounded-lg border border-line bg-surface px-5 py-4">
        {{-- Smartphone --}}
        <div class="md:hidden">
            <p class="text-caption font-semibold tracking-[0.08em] text-muted uppercase">
                Étape {{ $currentIndex === false ? 7 : $currentIndex + 1 }} sur 7 · {{ $currentIndex === false ? 'prêt au départ' : \Illuminate\Support\Str::after($steps[$currentIndex]['label'], '. ') }}
            </p>
            <div aria-hidden="true" class="mt-2 grid grid-cols-7 gap-1">
                @foreach ($steps as $step)
                    <span @class(['h-1.5 rounded-pill', 'bg-lagon' => $step['state'] === 'done', 'bg-marine' => $step['state'] === 'current', 'bg-line' => $step['state'] === 'todo'])></span>
                @endforeach
            </div>
            @if ($currentIndex !== false)
                <p class="mt-2 text-body text-ink">{{ $steps[$currentIndex]['hint'] }}</p>
            @endif
        </div>

        {{-- Tablette et ordinateur --}}
        <ol class="hidden gap-3 md:grid md:grid-cols-7">
            @foreach ($steps as $step)
                <li @if ($step['state'] === 'current') aria-current="step" @endif class="flex flex-col gap-1">
                    <span class="flex items-center gap-2">
                        <span aria-hidden="true" @class([
                            'flex size-7 shrink-0 items-center justify-center rounded-pill text-caption font-bold',
                            'bg-lagon text-white' => $step['state'] === 'done',
                            'bg-marine text-white' => $step['state'] === 'current',
                            'border border-line-strong bg-surface text-muted' => $step['state'] === 'todo',
                        ])>{{ $step['state'] === 'done' ? '✓' : $loop->iteration }}</span>
                        <span @class(['text-label', 'font-semibold text-marine' => $step['state'] === 'current', 'text-ink' => $step['state'] !== 'current'])>
                            {{ \Illuminate\Support\Str::after($step['label'], '. ') }}
                        </span>
                    </span>
                    <span class="text-caption text-muted">{{ $step['hint'] }}</span>
                    <span class="sr-only">{{ ['done' => 'faite', 'current' => 'en cours', 'todo' => 'à venir'][$step['state']] }}</span>
                </li>
            @endforeach
        </ol>
    </nav>
@endif
