{{-- client.meta (D130, lot S6) : description, adresse de référence et aperçu de partage d'une page
     du site public. Aucun script ni service étranger ; données structurées encodées par @json.
     Props : title, description, canonical (adresse sans paramètre), image (relative ou null),
             structured (tableau schema.org ou null). --}}
@props(['title', 'description' => null, 'canonical' => null, 'image' => null, 'structured' => null])
@php($address = $canonical ?? url()->current())
<link rel="canonical" href="{{ $address }}">
@if ($description !== null)
    <meta name="description" content="{{ $description }}">
    <meta property="og:description" content="{{ $description }}">
@endif
<meta property="og:title" content="{{ $title }}">
<meta property="og:type" content="website">
<meta property="og:url" content="{{ $address }}">
<meta property="og:image" content="{{ $image === null ? asset('images/pwa/icon-512.png') : url($image) }}">
<meta property="og:site_name" content="{{ __('Aviator Rent Car') }}">
<meta property="og:locale" content="fr_FR">
<meta name="twitter:card" content="summary">
@if ($structured !== null)
    <script type="application/ld+json">@json($structured)</script>
@endif
