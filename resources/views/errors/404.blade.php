{{-- 404 : adresse inconnue, ou page fermée (le texte ne dit pas laquelle : EnsureOnlineEnabled). --}}
<x-error-page title="Page introuvable" kind="no-result" :link="\App\Http\ErrorPageLink::for(request())">
    Cette page n'existe pas ou n'est plus disponible. Vérifiez l'adresse.
</x-error-page>
