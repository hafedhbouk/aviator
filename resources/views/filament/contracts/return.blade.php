{{-- Restitution (BO-Restitution, docs/ui/ecrans/13) : comparaison départ et retour, frais figés au retour,
     caution, étapes guidées (facture complémentaire, caution, clôture) dans l'en-tête de page (décision C19). --}}
@php
    /** @var \App\Filament\Resources\Contracts\Pages\ReturnContract $this */
    $contract = $this->contract();
    $departure = $this->inspection(\App\Enums\InspectionType::Departure);
    $return = $this->inspection(\App\Enums\InspectionType::Return);
    $charges = $this->charges();
    $deposit = $this->deposit();
    $fuel = ['Vide', '1/8', '1/4', '3/8', '1/2', '5/8', '3/4', '7/8', 'Plein'];
    $glyph = fn (\App\Enums\ChargeNature $nature): string => match ($nature->value) {
        'late_return' => '!',
        'damage' => '■',
        default => '▲',
    };
    $image = \App\Support\Ui\VehicleIllustration::for($contract->vehicle);
@endphp

<x-filament-panels::page>
    @if (! $this->isReturned())
        <x-av.state kind="empty" title="Retour pas encore enregistré">
            Enregistrez d'abord l'état des lieux de retour ; les frais y sont calculés puis figés.
            <x-slot:action>
                <x-av.button :href="\App\Filament\Resources\Contracts\ContractResource::getUrl('inspect', ['record' => $contract, 'type' => 'return'])">Enregistrer le retour</x-av.button>
            </x-slot:action>
        </x-av.state>
    @else
        <div class="flex flex-col gap-4">
            <x-av.card flush>
                <x-slot:title>Comparaison départ et retour (D-06)</x-slot:title>
                <div class="flex items-center gap-4 px-5 pt-4">
                    <x-av.vehicle-image :kind="$image['kind']" :color="$image['color']" :alt="$image['alt']" format="thumb" />
                    @if ($return?->mileage !== null && $departure?->mileage !== null && $return->mileage >= $departure->mileage)
                        <x-av.badge tone="success" glyph="●" label="Kilométrage de retour ≥ départ (RG-04)" />
                    @endif
                </div>
                <table class="mt-3 w-full text-body">
                    <caption class="sr-only">Comparaison départ et retour</caption>
                    <thead class="bg-bg text-caption font-semibold text-ink-700">
                        <tr>
                            <th scope="col" class="px-5 py-2.5 text-start">Élément</th>
                            <th scope="col" class="px-5 py-2.5 text-start">Départ</th>
                            <th scope="col" class="px-5 py-2.5 text-start">Retour</th>
                        </tr>
                    </thead>
                    <tbody class="tabular">
                        <tr class="border-t border-line">
                            <th scope="row" class="px-5 py-3 text-start font-semibold">Date et heure</th>
                            <td class="px-5 py-3">{{ \App\Support\Ui\Format::dateTime($contract->departed_at ?? $contract->starts_at) }}</td>
                            <td class="px-5 py-3">
                                {{ \App\Support\Ui\Format::dateTime($contract->returned_at) }}
                                @if ($contract->returned_at !== null && $contract->returned_at->greaterThan($contract->ends_at))
                                    <span class="font-semibold text-danger-700">· après le retour prévu ({{ \App\Support\Ui\Format::dateTime($contract->ends_at) }})</span>
                                @endif
                            </td>
                        </tr>
                        <tr class="border-t border-line">
                            <th scope="row" class="px-5 py-3 text-start font-semibold">Kilométrage</th>
                            <td class="px-5 py-3">{{ \App\Support\Ui\Format::km($departure?->mileage) }}</td>
                            <td class="px-5 py-3">{{ \App\Support\Ui\Format::km($return?->mileage) }}</td>
                        </tr>
                        <tr class="border-t border-line">
                            <th scope="row" class="px-5 py-3 text-start font-semibold">Carburant</th>
                            <td class="px-5 py-3">{{ $departure?->fuel_eighths === null ? '—' : $fuel[$departure->fuel_eighths] }}</td>
                            <td class="px-5 py-3">{{ $return?->fuel_eighths === null ? '—' : $fuel[$return->fuel_eighths] }}</td>
                        </tr>
                        <tr class="border-t border-line">
                            <th scope="row" class="px-5 py-3 text-start font-semibold">Dommages</th>
                            <td class="px-5 py-3">{{ $departure?->damages->count() ?? 0 }}</td>
                            <td class="px-5 py-3">
                                @php($new = $return?->damages->where('is_new', true)->count() ?? 0)
                                <span @class(['font-semibold text-danger-700' => $new > 0])>{{ $new }} nouveau{{ $new > 1 ? 'x' : '' }}</span>
                            </td>
                        </tr>
                        <tr class="border-t border-line">
                            <th scope="row" class="px-5 py-3 text-start font-semibold">Signature du client</th>
                            <td class="px-5 py-3">{{ $departure?->signature_path ? 'Signé' : '—' }}</td>
                            <td class="px-5 py-3">{{ $return?->signature_path ? 'Signé' : ($return?->customer_absent_reason ? 'Client absent' : '—') }}</td>
                        </tr>
                    </tbody>
                </table>
            </x-av.card>

            <div class="grid gap-4 xl:grid-cols-3">
                <x-av.card title="Frais calculés (D-09)" flush class="xl:col-span-2">
                    <x-slot:aside>figés au retour, selon le contrat et l'agence</x-slot:aside>
                    @if ($charges === [])
                        <x-av.state kind="success" title="Aucun frais au retour" />
                    @else
                        <ul>
                            @foreach ($charges as $charge)
                                <li class="flex items-start gap-3 border-b border-line-soft px-5 py-3">
                                    <span aria-hidden="true" class="font-bold text-warning-700">{{ $glyph($charge->nature) }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-body font-semibold text-ink">{{ $charge->label }}</span>
                                        <span class="block text-caption text-muted tabular">{{ rtrim(rtrim($charge->quantity, '0'), '.') }} × {{ \App\Support\Ui\Format::money($charge->unit_amount) }}</span>
                                    </span>
                                    <span class="text-amount font-semibold text-ink tabular">{{ \App\Support\Ui\Format::money($charge->amount) }}</span>
                                </li>
                            @endforeach
                            <li class="flex justify-between bg-bg px-5 py-3 text-title-3 font-semibold text-ink">
                                <span>Total des frais HT</span>
                                <span class="tabular">{{ \App\Support\Ui\Format::money($this->chargesTotal()) }}</span>
                            </li>
                        </ul>
                        <p class="px-5 py-3 text-caption text-ink-700">Ces frais sont repris par la facture de location (« Facturer ») si la période n'est pas encore facturée, sinon par une <strong>facture complémentaire</strong> liée au contrat (E-05) ; taxes et numéro sont attribués à la validation (A-08, RG-07).</p>
                    @endif
                </x-av.card>

                <x-av.card :title="$deposit === null ? 'Caution' : 'Caution · '.\App\Support\Ui\Format::money($deposit->amount_received).' · '.$deposit->paymentMethod->name">
                    @if ($deposit === null)
                        <p class="text-body text-muted">Aucune caution reçue pour ce contrat.</p>
                    @else
                        <p class="text-caption text-muted">Reçue le {{ \App\Support\Ui\Format::dateTime($deposit->received_at) }} · reçu {{ $deposit->receipt_number }}</p>
                        <ol class="mt-3 flex flex-col gap-2 text-body">
                            <li class="rounded-md border border-line px-3 py-2"><strong>1. Facturer les frais</strong> : « Facturer » si la location n'est pas encore facturée (les frais y sont repris), sinon « Facture complémentaire » ; codes fiscaux à choisir, puis validation.</li>
                            <li class="rounded-md border border-line px-3 py-2"><strong>2a. Restituer toute la caution</strong> : le client règle la facture au comptoir (« Restituer la caution »).</li>
                            <li class="rounded-md border border-line px-3 py-2"><strong>2b. Retenir les frais sur la caution</strong> : retenue soumise au super admin avec justificatifs (« Demander une retenue », F-04, F-05).</li>
                            <li class="rounded-md border border-line px-3 py-2"><strong>3. Clôturer le contrat</strong> une fois la caution traitée.</li>
                        </ol>
                        <p class="mt-3 text-caption text-muted">Reste détenu : <strong class="tabular">{{ \App\Support\Ui\Format::money($deposit->remaining()) }}</strong> · <a class="font-semibold text-lagon-700 hover:underline" href="{{ \App\Filament\Resources\Deposits\DepositResource::getUrl('view', ['record' => $deposit]) }}">ouvrir la fiche de la caution</a></p>
                    @endif
                </x-av.card>
            </div>
        </div>
    @endif
</x-filament-panels::page>
