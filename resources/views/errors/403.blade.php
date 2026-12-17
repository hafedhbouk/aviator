{{-- État « Accès non autorisé » (docs/ui/02-composants.md §2, x-av.state forbidden ; 03-navigation §1).
     Décision C14 : la tentative n'est pas encore journalisée, le texte ne l'annonce donc pas. --}}
<x-error-page title="Accès non autorisé" kind="forbidden" :link="\App\Http\ErrorPageLink::for(request())">
    @if (\App\Http\ErrorPageLink::isClientSurface(request()))
        Cette page ou cette action ne vous est pas ouverte.
    @else
        Cette page ou cette action n'est pas ouverte à votre profil. Si vous pensez en avoir besoin, adressez-vous au super admin.
    @endif
</x-error-page>
