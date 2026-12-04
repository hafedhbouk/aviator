{{-- x-av.vehicle-image : photo du véhicule (B-08) ou illustration de repli de sa catégorie, dans sa couleur (B-01).
     Props : kind (citadine|berline|suv|utilitaire), color (#hex de la fiche), photo (URL signée ou null),
             format (thumb|planning|card|main), alt. Source : maquette CarIllu, docs/ui/02-composants.md §5. --}}
@props(['kind' => 'citadine', 'color' => '#8C959D', 'photo' => null, 'format' => 'thumb', 'alt' => null])
@php
    $sizes = ['thumb' => 'w-16 h-11 rounded-md', 'planning' => 'w-[120px] h-[72px] rounded-md', 'card' => 'w-full aspect-[16/10]', 'main' => 'w-full aspect-[4/3] rounded-lg'];
    $hex = ltrim($color, '#');
    [$r, $g, $b] = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    $outline = (0.299 * $r + 0.587 * $g + 0.114 * $b) > 200 ? '#AEB8C0' : 'none';
    $uid = 'v' . substr(md5($kind . $color . uniqid()), 0, 6);
    $alt = $alt ?? 'Véhicule de catégorie ' . $kind;
    $kind = in_array($kind, ['citadine', 'berline', 'suv', 'utilitaire']) ? $kind : 'citadine';
@endphp
<div {{ $attributes->class([$sizes[$format] ?? $sizes['thumb'], 'relative overflow-hidden shrink-0']) }} style="background: linear-gradient(180deg, #F1F4F6 0%, #E2E8EC 100%)">
@if ($photo)
    <img src="{{ $photo }}" alt="{{ $alt }}" class="w-full h-full object-cover" loading="lazy">
@else
    @if ($kind === 'citadine')
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 240 120" width="100%" height="100%" preserveAspectRatio="xMidYMid meet" role="img" aria-label="{{ $alt }}">
      <defs>
        <linearGradient id="shine-{{ $uid }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FFFFFF" stop-opacity="0.42"/><stop offset="0.55" stop-color="#FFFFFF" stop-opacity="0.06"/><stop offset="1" stop-color="#000000" stop-opacity="0.10"/></linearGradient>
        <linearGradient id="glass-{{ $uid }}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#9FB8CC"/><stop offset="1" stop-color="#2C3E50"/></linearGradient>
      </defs>
      <ellipse cx="120" cy="111" rx="104" ry="5" fill="#0C2238" opacity="0.16"/>
      <path d="M22 92 L22 74 Q23 64 38 61 L74 56 Q92 38 112 34 L152 34 Q170 35 182 50 L200 60 Q216 63 219 74 L219 92 Z" fill="{{ $color }}" stroke="{{ $outline }}" stroke-width="1.2"/>
      <path d="M22 92 L22 74 Q23 64 38 61 L74 56 Q92 38 112 34 L152 34 Q170 35 182 50 L200 60 Q216 63 219 74 L219 92 Z" fill="url(#shine-{{ $uid }})"/>
      <rect x="26" y="82" width="190" height="9" rx="3" fill="#000000" opacity="0.14"/>
      <path d="M80 57 Q95 42 113 39 L150 39 Q164 40 174 52 L178 57 Z" fill="url(#glass-{{ $uid }})"/>
      <path d="M128 38 L126 58" stroke="{{ $color }}" stroke-width="4" fill="none"/>
      <path d="M80 58 L80 88 M128 58 L128 88 M176 58 L178 86" stroke="#000000" stroke-opacity="0.18" stroke-width="1" fill="none"/>
      <rect x="208" y="65" width="9" height="5" rx="2" fill="#F4F1E6"/>
      <rect x="23" y="65" width="5" height="7" rx="1.5" fill="#B4362E"/>
      <circle cx="62" cy="92" r="17" fill="#1E2730"/><circle cx="182" cy="92" r="17" fill="#1E2730"/>
      <circle cx="62" cy="92" r="9" fill="#C3CBD1"/><circle cx="182" cy="92" r="9" fill="#C3CBD1"/>
      <circle cx="62" cy="92" r="3" fill="#6B7680"/><circle cx="182" cy="92" r="3" fill="#6B7680"/>
    </svg>
    @elseif ($kind === 'berline')
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 240 120" width="100%" height="100%" preserveAspectRatio="xMidYMid meet" role="img" aria-label="{{ $alt }}">
      <defs>
        <linearGradient id="shine-{{ $uid }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FFFFFF" stop-opacity="0.42"/><stop offset="0.55" stop-color="#FFFFFF" stop-opacity="0.06"/><stop offset="1" stop-color="#000000" stop-opacity="0.10"/></linearGradient>
        <linearGradient id="glass-{{ $uid }}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#9FB8CC"/><stop offset="1" stop-color="#2C3E50"/></linearGradient>
      </defs>
      <ellipse cx="120" cy="111" rx="104" ry="5" fill="#0C2238" opacity="0.16"/>
      <path d="M12 92 L12 76 Q13 67 28 64 L70 58 Q90 40 114 36 L148 36 Q166 37 180 52 L214 58 Q228 62 229 74 L229 92 Z" fill="{{ $color }}" stroke="{{ $outline }}" stroke-width="1.2"/>
      <path d="M12 92 L12 76 Q13 67 28 64 L70 58 Q90 40 114 36 L148 36 Q166 37 180 52 L214 58 Q228 62 229 74 L229 92 Z" fill="url(#shine-{{ $uid }})"/>
      <rect x="16" y="82" width="210" height="9" rx="3" fill="#000000" opacity="0.14"/>
      <path d="M76 59 Q93 43 115 41 L147 41 Q162 42 173 55 L174 59 Z" fill="url(#glass-{{ $uid }})"/>
      <path d="M124 40 L122 60" stroke="{{ $color }}" stroke-width="4" fill="none"/>
      <path d="M76 60 L76 88 M124 60 L124 88 M174 60 L176 86" stroke="#000000" stroke-opacity="0.18" stroke-width="1" fill="none"/>
      <rect x="218" y="63" width="9" height="5" rx="2" fill="#F4F1E6"/>
      <rect x="13" y="66" width="5" height="7" rx="1.5" fill="#B4362E"/>
      <circle cx="54" cy="92" r="17" fill="#1E2730"/><circle cx="190" cy="92" r="17" fill="#1E2730"/>
      <circle cx="54" cy="92" r="9" fill="#C3CBD1"/><circle cx="190" cy="92" r="9" fill="#C3CBD1"/>
      <circle cx="54" cy="92" r="3" fill="#6B7680"/><circle cx="190" cy="92" r="3" fill="#6B7680"/>
    </svg>
    @elseif ($kind === 'suv')
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 240 120" width="100%" height="100%" preserveAspectRatio="xMidYMid meet" role="img" aria-label="{{ $alt }}">
      <defs>
        <linearGradient id="shine-{{ $uid }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FFFFFF" stop-opacity="0.42"/><stop offset="0.55" stop-color="#FFFFFF" stop-opacity="0.06"/><stop offset="1" stop-color="#000000" stop-opacity="0.10"/></linearGradient>
        <linearGradient id="glass-{{ $uid }}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#9FB8CC"/><stop offset="1" stop-color="#2C3E50"/></linearGradient>
      </defs>
      <ellipse cx="120" cy="111" rx="104" ry="5" fill="#0C2238" opacity="0.16"/>
      <path d="M16 94 L16 66 Q17 56 30 54 L60 50 L80 30 Q85 25 96 25 L170 25 Q182 25 189 34 L204 50 Q220 53 223 64 L223 94 Z" fill="{{ $color }}" stroke="{{ $outline }}" stroke-width="1.2"/>
      <path d="M16 94 L16 66 Q17 56 30 54 L60 50 L80 30 Q85 25 96 25 L170 25 Q182 25 189 34 L204 50 Q220 53 223 64 L223 94 Z" fill="url(#shine-{{ $uid }})"/>
      <rect x="20" y="83" width="200" height="9" rx="3" fill="#000000" opacity="0.14"/>
      <path d="M66 50 L84 31 Q88 29 96 29 L168 29 Q178 29 184 37 L196 50 Z" fill="url(#glass-{{ $uid }})"/>
      <path d="M128 28 L128 52 M96 30 L92 50" stroke="{{ $color }}" stroke-width="4" fill="none"/>
      <path d="M66 52 L66 90 M128 52 L128 90 M196 52 L198 86" stroke="#000000" stroke-opacity="0.18" stroke-width="1" fill="none"/>
      <rect x="211" y="58" width="9" height="5" rx="2" fill="#F4F1E6"/>
      <rect x="17" y="58" width="5" height="7" rx="1.5" fill="#B4362E"/>
      <circle cx="60" cy="94" r="19" fill="#1E2730"/><circle cx="184" cy="94" r="19" fill="#1E2730"/>
      <circle cx="60" cy="94" r="10" fill="#C3CBD1"/><circle cx="184" cy="94" r="10" fill="#C3CBD1"/>
      <circle cx="60" cy="94" r="3" fill="#6B7680"/><circle cx="184" cy="94" r="3" fill="#6B7680"/>
    </svg>
    @elseif ($kind === 'utilitaire')
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 240 120" width="100%" height="100%" preserveAspectRatio="xMidYMid meet" role="img" aria-label="{{ $alt }}">
      <defs>
        <linearGradient id="shine-{{ $uid }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FFFFFF" stop-opacity="0.42"/><stop offset="0.55" stop-color="#FFFFFF" stop-opacity="0.06"/><stop offset="1" stop-color="#000000" stop-opacity="0.10"/></linearGradient>
        <linearGradient id="glass-{{ $uid }}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#9FB8CC"/><stop offset="1" stop-color="#2C3E50"/></linearGradient>
      </defs>
      <ellipse cx="120" cy="111" rx="104" ry="5" fill="#0C2238" opacity="0.16"/>
      <path d="M14 94 L14 38 Q14 26 28 25 L156 25 Q170 25 180 38 L198 60 Q222 64 225 76 L225 94 Z" fill="{{ $color }}" stroke="{{ $outline }}" stroke-width="1.2"/>
      <path d="M14 94 L14 38 Q14 26 28 25 L156 25 Q170 25 180 38 L198 60 Q222 64 225 76 L225 94 Z" fill="url(#shine-{{ $uid }})"/>
      <rect x="18" y="84" width="204" height="9" rx="3" fill="#000000" opacity="0.14"/>
      <path d="M158 31 Q168 31 175 40 L190 58 L158 58 Z" fill="url(#glass-{{ $uid }})"/>
      <path d="M150 26 L150 92" stroke="{{ $color }}" stroke-width="4" fill="none"/>
      <path d="M150 30 L150 90 M100 30 L100 90" stroke="#000000" stroke-opacity="0.18" stroke-width="1" fill="none"/>
      <rect x="214" y="66" width="9" height="5" rx="2" fill="#F4F1E6"/>
      <rect x="15" y="54" width="5" height="7" rx="1.5" fill="#B4362E"/>
      <circle cx="56" cy="94" r="18" fill="#1E2730"/><circle cx="188" cy="94" r="18" fill="#1E2730"/>
      <circle cx="56" cy="94" r="9" fill="#C3CBD1"/><circle cx="188" cy="94" r="9" fill="#C3CBD1"/>
      <circle cx="56" cy="94" r="3" fill="#6B7680"/><circle cx="188" cy="94" r="3" fill="#6B7680"/>
    </svg>
    @endif
@endif
</div>
