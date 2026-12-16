{{-- C-Compte, « Demander la suppression de mon compte » (L-05, D119, lot L17) : confirmation, mot
     de passe saisi de nouveau ; compte fermé tout de suite, données effacées par Aviator ensuite.
     Impossible en ligne avec une réservation à venir ou une location en cours. --}}
<x-client.layout :title="__('Supprimer mon compte')" :back="['url' => route('client.account'), 'label' => __('Mon compte')]">
    <x-client.form-card :title="__('Supprimer mon compte')">
        <x-av.alert tone="warning" :title="__('Ce qui se passe')">
            <ul class="flex list-disc flex-col gap-1 pl-4">
                <li>{{ __('Votre compte est fermé tout de suite : vous ne pourrez plus vous connecter.') }}</li>
                <li>{{ __('Aviator efface ensuite vos coordonnées, vos pièces envoyées, vos messages et vos préférences.') }}</li>
                <li>{{ __('Vos factures, contrats et cautions sont conservés pendant la durée fixée par la loi.') }}</li>
            </ul>
        </x-av.alert>
        @if ($blocker !== null)
            <x-av.state kind="locked" :title="__('Suppression impossible pour le moment')" class="rounded-xl border border-line bg-surface">
                {{ $blocker }}
            </x-av.state>
        @else
            <form method="POST" action="{{ route('client.deletion.store') }}" class="flex flex-col gap-4 rounded-xl border border-line bg-surface p-4" novalidate>
                @csrf
                <x-client.password :label="__('Votre mot de passe')" />
                <div class="flex flex-col gap-1">
                    <label class="flex items-start gap-3 text-body text-ink">
                        <input type="checkbox" name="confirm" value="1" class="mt-0.5 size-6 shrink-0 rounded-sm accent-lagon">
                        <span>{{ __('Je demande la suppression de mon compte. Je comprends qu\'elle est définitive.') }}</span>
                    </label>
                    @error('confirm')
                        <span class="text-caption font-semibold text-danger-700">{{ $message }}</span>
                    @enderror
                </div>
                <x-av.button type="submit" variant="danger" size="xl" block>{{ __('Supprimer mon compte') }}</x-av.button>
            </form>
        @endif
        <p class="text-center text-body"><a href="{{ route('client.account') }}" class="inline-flex min-h-11 items-center text-lagon-700 underline underline-offset-2">{{ __('Garder mon compte') }}</a></p>
    </x-client.form-card>
</x-client.layout>
