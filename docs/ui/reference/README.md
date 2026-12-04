# Référence · code source des maquettes

Ce dossier contient le code HTML des maquettes validées (un fichier `.dc.html` par écran, plus les planches du design system et le composant d'illustration `CarIllu`).

**À quoi il sert :** vérifier une valeur précise qui n'est pas écrite dans `docs/ui/` (une marge, une largeur de colonne, l'ordre exact de deux éléments, un libellé).

**À quoi il ne sert pas :** ce n'est **pas du code à copier** dans Laravel. Les vues se construisent avec Filament, Blade, Livewire et les composants `x-av.*`, en suivant `docs/ui/`. En cas d'écart entre ce code et `docs/ui/`, c'est `docs/ui/` qui fait foi.

## Comment lire un fichier `.dc.html`

- Le gabarit est entre `<x-dc>` et `</x-dc>` : HTML avec styles en ligne (les valeurs hexadécimales correspondent aux tokens de `tokens/aviator-theme.css`).
- `{{ nom }}` : valeur calculée, fournie par la classe JavaScript en bas du fichier.
- `<sc-for list="{{ liste }}" as="x">` : répétition (équivaut à `@foreach`).
- `<sc-if value="{{ condition }}">` : affichage conditionnel (équivaut à `@if`).
- `<dc-import name="CarIllu" kind="suv" color="#2B2F36" …>` : illustration de véhicule, réalisée en Laravel par `assets/vehicle-image.blade.php` (`x-av.vehicle-image`).
- Le script `class Component extends DCLogic` contient les **données de démonstration** et la logique d'interaction du prototype (`this.state`, `setState`). Les données ne sont pas des données de départ ; la logique illustre le comportement attendu, elle ne remplace pas les services métier (disponibilité, tarification, facturation, cautions).
- `support.js` et les images `/_blob/…` ne sont disponibles que dans l'outil de design : ouverts tels quels dans un navigateur, ces fichiers ne s'affichent pas correctement. Pour voir l'écran, utiliser la capture `docs/ui/captures/<ID>.png`.
- Les contrôles « Démo » ou « Démonstration » ne sont pas à implémenter.
