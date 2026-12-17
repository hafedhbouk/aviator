{{-- Application installable et notifications push (J-11, J-12, D85, D86). --}}
<link rel="manifest" href="{{ route('pwa.manifest') }}">
<meta name="theme-color" content="{{ \App\Support\Ui\DesignTokens::color('marine-900') }}">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="Aviator">
<link rel="apple-touch-icon" href="{{ asset('images/pwa/apple-touch-icon.png') }}">
@if (filled(config('webpush.vapid.public_key')) && config('aviator.push.enabled'))
    <meta name="aviator-push-key" content="{{ config('webpush.vapid.public_key') }}">
@endif
<meta name="aviator-sw" content="{{ route('pwa.service-worker', absolute: false) }}" data-scope="{{ \App\Http\Controllers\PwaController::SCOPE }}">
@vite(['resources/js/push.js', 'resources/js/session-expired.js'])
