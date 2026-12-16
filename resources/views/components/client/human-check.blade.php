{{-- Contrôle anti-robots des formulaires publics (D111, App\Support\Client\HumanCheck) :
     champ piège masqué aux personnes (y compris aux lecteurs d'écran) et heure d'affichage chiffrée. --}}
<div class="hidden" aria-hidden="true">
    <label for="{{ \App\Support\Client\HumanCheck::HONEYPOT }}">{{ __('Ne pas remplir ce champ') }}</label>
    <input type="text" id="{{ \App\Support\Client\HumanCheck::HONEYPOT }}" name="{{ \App\Support\Client\HumanCheck::HONEYPOT }}" value="" tabindex="-1" autocomplete="off">
</div>
<input type="hidden" name="{{ \App\Support\Client\HumanCheck::TIMESTAMP }}" value="{{ app(\App\Support\Client\HumanCheck::class)->token() }}">
