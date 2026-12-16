{{-- C-Compte (docs/ui/ecrans/18-espace-client.md, L-03) : profil lu par
     App\Domain\CustomerPortal\Profile\MyProfile ; pièces (L-04) par MyDocuments. Rattachement (L3, L-02).
     Notifications (L-20) : cinq interrupteurs, appareil de ce téléphone (resources/js/client.js),
     centre de notifications. Données personnelles (L-05, D119, lot L17) : export et suppression. --}}
@php
    /** @var \App\Domain\CustomerPortal\Profile\ProfileOverview $profile */
    /** @var list<\App\Domain\CustomerPortal\Profile\DocumentCard> $documents */
    $f = \App\Support\Ui\Format::class;
    $initials = collect(preg_split('/\s+/u', trim($profile->name)) ?: [])->filter()->take(2)
        ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
    $meta = collect([
        $profile->sinceYear !== null ? __('Client depuis :year', ['year' => $profile->sinceYear]) : null,
        $profile->hasRecord ? $profile->rentals.' '.($profile->rentals > 1 ? 'locations' : 'location') : null,
    ])->filter()->implode(' · ');
    $card = 'overflow-hidden rounded-xl border border-line bg-surface';
    $row = 'flex items-center justify-between gap-3 border-t border-line-soft min-h-11 px-3.5 py-2.5 text-body';
@endphp
<x-client.layout :title="__('Mon compte')">
    <section class="flex flex-col gap-4 px-4 py-5">
        <div class="flex items-center gap-3.5">
            <span aria-hidden="true" class="flex size-14 shrink-0 items-center justify-center rounded-pill bg-cuivre text-title-2 font-bold text-marine-900">{{ $initials }}</span>
            <div class="flex flex-col gap-0.5">
                <h1 class="font-display text-title-1 font-extrabold text-marine">{{ $profile->name }}</h1>
                @if ($meta !== '')
                    <span class="text-label text-muted">{{ $meta }}</span>
                @endif
            </div>
        </div>

        @if (session('status'))
            <x-av.alert tone="success">{{ session('status') }}</x-av.alert>
        @endif

        <section aria-labelledby="coordonnees" class="{{ $card }}">
            <div class="flex items-center justify-between px-3.5 py-3">
                <h2 id="coordonnees" class="text-title-3 font-semibold text-ink">{{ __('Coordonnées') }}</h2>
                @if ($profile->hasRecord)
                    <a href="{{ route('client.account.contact') }}" class="flex min-h-11 items-center text-body font-semibold text-lagon-700 underline underline-offset-2">{{ __('Modifier') }}</a>
                @endif
            </div>
            <div class="{{ $row }}"><span class="text-muted">{{ __('E-mail') }}</span>
                <span class="text-right">{{ $profile->emailVerified ? __(':email · ✓ vérifié', ['email' => $profile->email ?? '—']) : ($profile->email ?? '—') }}</span></div>
            <div class="{{ $row }}"><span class="text-muted">{{ __('Téléphone') }}</span><span class="text-right tabular-nums">{{ $profile->phone ?? '—' }}</span></div>
            @if ($profile->hasRecord)
                <div class="{{ $row }}"><span class="text-muted">{{ __('Adresse') }}</span><span class="text-right">{{ $profile->address ?? '—' }}</span></div>
            @endif
        </section>

        @if (! $profile->hasRecord)
            <x-av.alert tone="info">
                {{ __('Vos coordonnées, conducteurs et préférences s\'enregistrent sur votre fiche client : elle est créée à votre première réservation, ou après le rattachement à votre fiche d\'agence.') }}
            </x-av.alert>
            @if ($account->customer_id === null)
                <span class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('client.link') }}" class="inline-flex min-h-11 items-center text-body font-semibold text-lagon-700 underline underline-offset-2">{{ __('Déjà client d\'une agence ? Retrouver mes locations') }}</a>
                    @if ($account->link_status !== \App\Enums\CustomerLinkStatus::None)
                        <x-av.badge :status="$account->link_status" />
                    @endif
                </span>
            @endif
        @else
            <section aria-labelledby="documents" class="{{ $card }}">
                <h2 id="documents" class="px-3.5 py-3 text-title-3 font-semibold text-ink">{{ __('Mes documents') }}</h2>
                @foreach ($documents as $document)
                    <div class="{{ $row }}">
                        <span class="flex flex-col items-start gap-1">
                            <strong class="font-semibold text-ink">{{ $document->slot->label() }}</strong>
                            <x-av.badge :tone="$document->tone" :glyph="$document->glyph" :label="$document->status" />
                        </span>
                        <a href="{{ route('client.account.documents.edit', ['slot' => $document->slot->value]) }}"
                           class="flex min-h-11 shrink-0 items-center rounded-lg border border-line-strong px-3 text-label font-semibold text-lagon-700">{{ $document->action }}</a>
                    </div>
                @endforeach
                <p class="border-t border-line-soft px-3.5 py-2.5 text-caption text-muted">{{ __('Vos pièces sont vérifiées par l\'agence avant le départ. Elles ne sont visibles que par Aviator.') }}</p>
            </section>

            <section aria-labelledby="conducteurs" class="{{ $card }}">
                <h2 id="conducteurs" class="px-3.5 py-3 text-title-3 font-semibold text-ink">{{ __('Conducteurs supplémentaires') }}</h2>
                @foreach ($profile->drivers as $driver)
                    <div class="{{ $row }}">
                        <span class="flex flex-col gap-0.5">
                            <strong class="font-semibold text-ink">{{ $driver->name }}</strong>
                            <span class="text-caption text-muted">
                                {{ $driver->licenseExpiresOn !== null ? __('Permis valable jusqu\'au :date · vérifié par l\'agence au départ', ['date' => $f::date($driver->licenseExpiresOn)]) : __('Permis sans date de fin · vérifié par l\'agence au départ') }}
                            </span>
                        </span>
                        @if ($driver->editable)
                            <a href="{{ route('client.account.drivers.edit', ['driver' => $driver->publicId]) }}" class="inline-flex min-h-11 items-center text-label font-semibold text-lagon-700 underline underline-offset-2">{{ __('Modifier') }}</a>
                        @else
                            <span class="text-caption text-muted">{{ __('à modifier à l\'agence') }}</span>
                        @endif
                    </div>
                @endforeach
                <a href="{{ route('client.account.drivers.create') }}" class="flex h-12 items-center justify-center border-t border-line-soft text-body font-semibold text-lagon-700">{{ __('+ Ajouter un conducteur') }}</a>
            </section>

            <section aria-labelledby="preferences" class="{{ $card }}">
                <h2 id="preferences" class="px-3.5 py-3 text-title-3 font-semibold text-ink">{{ __('Notifications et préférences') }}</h2>
                @foreach ($notificationPreferences as $type => $preference)
                    <form method="POST" action="{{ route('client.notifications.preference') }}" class="{{ $row }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="type" value="{{ $type }}">
                        <input type="hidden" name="active" value="{{ $preference['enabled'] ? '0' : '1' }}">
                        <span id="notification-{{ $type }}" class="text-ink">{{ $preference['label'] }}</span>
                        <button type="submit" role="switch" aria-checked="{{ $preference['enabled'] ? 'true' : 'false' }}" aria-labelledby="notification-{{ $type }}"
                                @class([
                                    'relative inline-flex h-7 w-12 shrink-0 items-center rounded-pill px-0.5 transition-colors before:absolute before:inset-x-0 before:-inset-y-2',
                                    'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lagon',
                                    'justify-end bg-lagon' => $preference['enabled'],
                                    'justify-start bg-line-strong' => ! $preference['enabled'],
                                ])>
                            <span aria-hidden="true" class="size-6 rounded-pill bg-surface shadow-sm"></span>
                        </button>
                    </form>
                @endforeach
                <form method="POST" action="{{ route('client.account.consent') }}" class="{{ $row }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="marketing" value="{{ $profile->marketingConsent ? '0' : '1' }}">
                    <span class="flex flex-col gap-0.5">
                        <span id="consentement" class="text-ink">{{ __('Offres et messages commerciaux') }}</span>
                        <span class="text-caption text-muted">
                            @if ($profile->consentRecordedAt === null)
                                {{ __('Votre consentement, modifiable à tout moment') }}
                            @elseif ($profile->marketingConsent)
                                {{ __('Votre consentement, modifiable à tout moment · donné le :date', ['date' => $f::date($profile->consentRecordedAt)]) }}
                            @else
                                {{ __('Votre consentement, modifiable à tout moment · retiré le :date', ['date' => $f::date($profile->consentRecordedAt)]) }}
                            @endif
                        </span>
                    </span>
                    <button type="submit" role="switch" aria-checked="{{ $profile->marketingConsent ? 'true' : 'false' }}" aria-labelledby="consentement"
                            @class([
                                'relative inline-flex h-7 w-12 shrink-0 items-center rounded-pill px-0.5 transition-colors before:absolute before:inset-x-0 before:-inset-y-2',
                                'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lagon',
                                'justify-end bg-lagon' => $profile->marketingConsent,
                                'justify-start bg-line-strong' => ! $profile->marketingConsent,
                            ])>
                        <span aria-hidden="true" class="size-6 rounded-pill bg-surface shadow-sm"></span>
                    </button>
                </form>
                {{-- Appareil de ce téléphone : état et bouton remplis par resources/js/client.js (AviatorPush). --}}
                <div class="{{ $row }}" data-push-device
                     data-subscribe-url="{{ route('client.notifications.subscribe') }}" data-unsubscribe-url="{{ route('client.notifications.unsubscribe') }}">
                    <span class="flex flex-col gap-0.5">
                        <span class="text-ink">{{ __('Ce téléphone') }}</span>
                        <span class="text-caption text-muted" data-push-status role="status">{{ __('Vérification…') }}</span>
                    </span>
                    <button type="button" hidden data-push-toggle
                            class="flex min-h-11 shrink-0 items-center rounded-lg border border-line-strong px-3 text-label font-semibold text-ink hover:bg-bg"></button>
                </div>
                <a href="{{ route('client.notifications') }}" class="{{ $row }} font-semibold text-lagon-700">
                    <span>{{ __('Toutes mes notifications') }}</span>
                    @if ($unreadNotifications > 0)
                        <span class="flex h-5 min-w-5 items-center justify-center rounded-pill bg-danger px-1.5 text-caption leading-none font-bold text-white tabular-nums">{{ $unreadNotifications }}<span class="sr-only"> {{ $unreadNotifications > 1 ? __('non lues') : __('non lue') }}</span></span>
                    @endif
                </a>
                <p class="border-t border-line-soft px-3.5 py-2.5 text-caption text-muted">{{ __('Notifications sur ce téléphone uniquement, jamais par SMS. Tout reste consultable dans votre espace.') }}</p>
            </section>
        @endif

        @if ($referralUrl !== null)
            {{-- Parrainage (L-22, lot L18) : lien sans donnée personnelle ; ni parrain ni filleuls affichés ici. --}}
            <section aria-labelledby="parrainage" class="{{ $card }}">
                <h2 id="parrainage" class="px-3.5 pt-3 text-title-3 font-semibold text-ink">{{ __('Recommander Aviator') }}</h2>
                <p class="px-3.5 pt-1 pb-2.5 text-label text-ink-700">{{ __('Partagez votre lien avec un proche : il crée son compte et réserve en ligne.') }}</p>
                <div class="flex items-center gap-2 border-t border-line-soft px-3.5 py-2.5">
                    <label for="lien-parrainage" class="sr-only">{{ __('Votre lien de parrainage') }}</label>
                    <input id="lien-parrainage" type="text" readonly value="{{ $referralUrl }}" class="h-11 min-w-0 flex-1 rounded-md border border-line bg-bg px-2.5 py-2 text-label text-ink" data-select-on-focus>
                    <button type="button" data-share-url="{{ $referralUrl }}" data-share-title="{{ __('Aviator Rent Car') }}" data-copied="{{ __('Lien copié') }}"
                            class="flex min-h-11 shrink-0 items-center rounded-md border border-lagon px-3 text-label font-semibold text-lagon-700 hover:bg-lagon-50">{{ __('Partager') }}</button>
                </div>
            </section>
        @endif

        <section aria-labelledby="donnees" class="{{ $card }}">
            <h2 id="donnees" class="px-3.5 py-3 text-title-3 font-semibold text-ink">{{ __('Mes données personnelles') }}</h2>
            <a href="{{ route('client.data') }}" class="{{ $row }} font-semibold text-lagon-700">
                <span>{{ __('Télécharger mes données') }}</span><span aria-hidden="true">›</span>
            </a>
            <a href="{{ route('client.deletion') }}" class="{{ $row }} font-semibold text-danger-700">
                <span>{{ __('Demander la suppression de mon compte') }}</span><span aria-hidden="true">›</span>
            </a>
        </section>

        <div class="flex items-center justify-between text-body">
            <span class="text-ink-700">{{ __('Langue') }}</span><strong class="text-ink">{{ __('Français') }}</strong>
        </div>
        <div class="flex flex-col items-start gap-1">
            <a href="{{ route('client.account.password') }}" class="inline-flex min-h-11 items-center text-body font-semibold text-lagon-700 underline underline-offset-2">{{ __('Changer mon mot de passe') }}</a>
            <form method="POST" action="{{ route('client.logout') }}">
                @csrf
                <x-av.button type="submit" variant="link" class="min-h-11 text-ink-700">{{ __('Se déconnecter') }}</x-av.button>
            </form>
        </div>
    </section>
</x-client.layout>
