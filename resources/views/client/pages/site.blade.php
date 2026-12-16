{{-- Page de présentation du site public (D122, lot S4) : version publiée par le super admin,
     jamais un brouillon (PublicSite). Les questions fréquentes s'ouvrent une à une. --}}
<x-client.layout :title="$content->title" :description="\Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($content->intro ?? $content->blocks[0]['text'] ?? $content->title), 155)">
    <x-client.site-content :content="$content" :collapsible="$collapsible">
        <h1 class="font-display text-title-1 font-extrabold text-marine">{{ $content->title }}</h1>
    </x-client.site-content>
</x-client.layout>
