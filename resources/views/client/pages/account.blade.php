{{-- C-Compte (docs/ui/ecrans/18-espace-client.md). TODO(L3 à L5) : coordonnées, documents,
     conducteurs, notifications et données personnelles. --}}
<x-client.layout title="Mon compte">
    <section class="flex flex-col gap-4 px-4 py-5">
        <h1 class="font-display text-title-1 font-extrabold text-marine">{{ $account?->name }}</h1>
        @if (session('status'))
            <x-av.alert tone="success">{{ session('status') }}</x-av.alert>
        @endif
        <div class="flex flex-col items-start gap-4">
            <a href="{{ route('client.account.password') }}" class="text-body font-semibold text-lagon-700 underline underline-offset-2">Changer mon mot de passe</a>
            <form method="POST" action="{{ route('client.logout') }}">
                @csrf
                <x-av.button type="submit" variant="link" class="text-ink-700">Se déconnecter</x-av.button>
            </form>
        </div>
    </section>
</x-client.layout>
