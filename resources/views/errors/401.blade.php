{{-- 401 : connexion exigée. --}}
<x-error-page title="Connexion nécessaire" kind="forbidden" :link="\App\Http\ErrorPageLink::for(request())">
    Connectez-vous pour ouvrir cette page.
</x-error-page>
