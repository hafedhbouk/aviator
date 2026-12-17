{{-- 419 : session ou formulaire expiré. --}}
<x-error-page title="Page expirée" kind="pending" :link="\App\Http\ErrorPageLink::for(request())">
    Cette page est restée ouverte trop longtemps. Revenez en arrière, rechargez la page, puis recommencez.
</x-error-page>
