{{-- Carte de formulaire de l'espace client : titre, sous-titre, erreurs générales (« form »),
     message d'information de la session (« status »). --}}
@props(['title', 'subtitle' => null])
<section class="flex flex-col gap-4 px-4 py-5">
    <header class="flex flex-col gap-1">
        <h1 class="font-display text-title-1 font-extrabold text-marine">{{ $title }}</h1>
        @if ($subtitle)
            <p class="text-body text-muted">{{ $subtitle }}</p>
        @endif
    </header>
    @if (session('status'))
        <x-av.alert tone="info">{{ session('status') }}</x-av.alert>
    @endif
    @error('form')
        <x-av.alert tone="danger">{{ $message }}</x-av.alert>
    @enderror
    {{ $slot }}
</section>
