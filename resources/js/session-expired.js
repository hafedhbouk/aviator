// Session expirée pendant que la page est ouverte : Livewire pose sa question en anglais
// (« This page has expired »), et une notification de Filament échouerait comme la requête.
let asked = false

document.addEventListener('livewire:init', () => {
    window.Livewire.interceptRequest(({ onError }) => {
        onError(({ response, preventDefault }) => {
            if (response?.status !== 419) {
                return
            }

            preventDefault()

            if (asked) {
                return
            }

            asked = true

            if (window.confirm('Votre session a expiré.\nVoulez-vous recharger la page ?')) {
                window.location.reload()
            }
        })
    })
})
