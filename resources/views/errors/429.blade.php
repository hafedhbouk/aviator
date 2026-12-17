{{-- 429 : trop de demandes en peu de temps. --}}
<x-error-page title="Trop de demandes" kind="pending" :link="\App\Http\ErrorPageLink::for(request())">
    Vous avez fait trop de demandes en peu de temps. Attendez une minute, puis réessayez.
</x-error-page>
