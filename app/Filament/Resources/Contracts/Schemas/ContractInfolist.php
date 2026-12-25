<?php

namespace App\Filament\Resources\Contracts\Schemas;

use App\Domain\Billing\InvoiceBalance;
use App\Domain\Rental\Actions\ManageDamageFile;
use App\Enums\ApprovalStatus;
use App\Enums\ContractStatus;
use App\Enums\InvoiceStatus;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Contract;
use App\Models\ContractAmendment;
use App\Models\ContractCharge;
use App\Models\ContractExtension;
use App\Models\DamageFile;
use App\Models\DamageFileDocument;
use App\Models\Deposit;
use App\Models\Driver;
use App\Models\Invoice;
use App\Support\Money\Money;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/**
 * Fiche d'un contrat, en lecture (BO-Contrat-Detail) : cartes Véhicule, État des lieux de départ,
 * Documents (D-10) et Historique (ContractCards), puis conditions et montants figés à la création.
 */
class ContractInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $at = fn ($state): string => $state?->timezone((string) config('app.timezone'))->format('d/m/Y H:i') ?? '—';
        $money = fn (?Money $state): string => $state?->format() ?? '—';
        $approval = fn (string $field, string $label): TextEntry => TextEntry::make("{$field}.status")->label($label)->badge()
            ->formatStateUsing(fn (ApprovalStatus $state): string => $state->label())
            ->color(fn (ApprovalStatus $state): string => $state->color())
            ->visible(fn (Contract $record): bool => $record->getAttribute("{$field}_id") !== null);

        return $schema
            ->components([
                View::make('filament.contracts.progress')->columnSpanFull()
                    ->visible(fn (Contract $record): bool => $record->status === ContractStatus::Draft),
                View::make('filament.contracts.cards')->columnSpanFull(),
                Section::make('Contrat')->columnSpanFull()->columns(4)->schema([
                    TextEntry::make('number')->label('Numéro'),
                    TextEntry::make('status')->label('Statut')->badge()
                        ->formatStateUsing(fn (ContractStatus $state): string => $state->label())
                        ->color(fn (ContractStatus $state): string => $state->color()),
                    TextEntry::make('customer_name')->label('Client')
                        ->state(fn (Contract $record): string => $record->customer->displayName()),
                    TextEntry::make('agency.name')->label('Agence de départ et de retour'),
                    TextEntry::make('vehicle_label')->label('Véhicule')
                        ->state(fn (Contract $record): string => $record->vehicle->label()),
                    TextEntry::make('starts_at')->label('Départ prévu')->formatStateUsing($at),
                    TextEntry::make('ends_at')->label('Retour prévu')->formatStateUsing($at),
                    TextEntry::make('reservation.number')->label('Réservation')->placeholder('Saisie au comptoir')
                        ->url(fn (Contract $record): ?string => $record->reservation_id === null ? null : ReservationResource::getUrl('view', ['record' => $record->reservation_id])),
                    TextEntry::make('departed_at')->label('Parti le')->formatStateUsing($at)->placeholder('—'),
                    TextEntry::make('legacy_reference')->label('Contrat d\'origine (ancien système)')
                        ->visible(fn (Contract $record): bool => $record->legacy_reference !== null),
                    TextEntry::make('returned_at')->label('Restitué le')->formatStateUsing($at)->placeholder('—'),
                    TextEntry::make('closed_at')->label('Clôturé le')->formatStateUsing($at)->placeholder('—'),
                    TextEntry::make('cancellation_reason')->label('Motif d\'annulation')
                        ->visible(fn (Contract $record): bool => $record->status === ContractStatus::Cancelled),
                    $approval('discountApproval', 'Remise : approbation'),
                    $approval('overrideApproval', 'Dérogation à la liste noire'),
                ]),
                Section::make('Conducteurs')->columnSpanFull()->schema([
                    TextEntry::make('drivers_list')->label('Conducteurs autorisés')->listWithLineBreaks()->bulleted()
                        ->placeholder('Aucun conducteur : un conducteur principal est obligatoire avant le départ.')
                        ->state(fn (Contract $record): array => $record->drivers()->get()->map(function (Driver $driver): string {
                            $pivot = $driver->getRelationValue('pivot');
                            $checks = json_decode((string) $pivot?->getAttribute('checks'), true);
                            $warnings = is_array($checks) && is_array($checks['warnings'] ?? null) ? $checks['warnings'] : [];

                            return "{$driver->first_name} {$driver->last_name}"
                                .((bool) $pivot?->getAttribute('is_primary') ? ' — conducteur principal' : '')
                                .($warnings === [] ? '' : ' — '.implode(' ', $warnings));
                        })->all()),
                ]),
                Section::make('Prolongations')->columnSpanFull()
                    ->visible(fn (Contract $record): bool => $record->extensions()->exists())
                    ->schema([
                        TextEntry::make('extensions_list')->label('Prolongations (contrôle de disponibilité tracé)')->listWithLineBreaks()->bulleted()
                            ->state(fn (Contract $record): array => $record->extensions()->get()->map(fn (ContractExtension $extension): string => sprintf(
                                'Du %s au %s : %d jour(s), %s HT%s',
                                $extension->previous_ends_at->timezone((string) config('app.timezone'))->format('d/m/Y H:i'),
                                $extension->new_ends_at->timezone((string) config('app.timezone'))->format('d/m/Y H:i'),
                                $extension->added_days,
                                $extension->total_amount->format(),
                                $extension->discount_amount->isZero() ? '' : ' (remise '.$extension->discount_amount->format().')',
                            ))->all()),
                    ]),
                Section::make('Frais figés au retour (HT, sans taxe : qualifiés à la facture)')->columnSpanFull()
                    ->visible(fn (Contract $record): bool => $record->charges()->exists())
                    ->schema([
                        TextEntry::make('charges_list')->label('Frais')->listWithLineBreaks()->bulleted()
                            ->state(fn (Contract $record): array => $record->charges()->get()->map(fn (ContractCharge $charge): string => "{$charge->label} : {$charge->amount->format()}"
                                .(($charge->calculation['capped'] ?? false) ? ' (plafonné par la franchise)' : ''))->all()),
                    ]),
                Section::make('Dossiers de dommage (justificatifs)')->columnSpanFull()
                    ->visible(fn (Contract $record): bool => $record->damageFiles()->exists())
                    ->schema([
                        TextEntry::make('damage_files_list')->label('Dossiers')->listWithLineBreaks()->bulleted()->html()
                            ->state(fn (Contract $record): array => $record->damageFiles()->with(['damage', 'documents'])->get()->map(function (DamageFile $file): string {
                                $documents = $file->documents->map(fn (DamageFileDocument $document): string => '<a class="underline" target="_blank" href="'
                                    .e(route('filament.admin.private-files.damage-document', ['document' => $document->id])).'">'.e($document->kind->label()).'</a>')->implode(', ');

                                return e("{$file->damage->zone->label()} : {$file->damage->description}")
                                    .' — '.($file->isComplete() ? 'complet' : 'incomplet : '.e(implode(', ', app(ManageDamageFile::class)->missing($file))).' à joindre')
                                    .($documents === '' ? '' : ' — '.$documents);
                            })->all()),
                        // Avenant « Évolutions du parc », lot E4 : comparer les photos du départ et du retour.
                        TextEntry::make('damage_files_photos')->hiddenLabel()->html()
                            ->state(fn (Contract $record): string => '<a class="font-semibold text-lagon-700 underline" href="'
                                .e(ContractResource::getUrl('photos', ['record' => $record])).'">Comparer les photos départ / retour</a>'
                                // Complément, lot C2d : dossier photo imprimable.
                                .' · <a class="font-semibold text-lagon-700 underline" href="'
                                .e(route('filament.admin.documents.photo-file', ['contract' => $record->id])).'">Dossier photo (PDF)</a>'),
                    ]),
                Section::make('Avenants')->columnSpanFull()
                    ->visible(fn (Contract $record): bool => $record->amendments()->exists())
                    ->schema([
                        TextEntry::make('amendments_list')->label('Avenants')->listWithLineBreaks()->bulleted()
                            ->state(fn (Contract $record): array => $record->amendments()->get()->map(fn (ContractAmendment $amendment): string => sprintf(
                                '%s, %s : %s (motif : %s)',
                                $amendment->created_at?->timezone((string) config('app.timezone'))->format('d/m/Y H:i') ?? '—',
                                $amendment->typeLabel(),
                                $amendment->type === ContractAmendment::NOTE ? (string) ($amendment->changes['note'] ?? '') : (string) ($amendment->changes['driver']['name'] ?? ''),
                                $amendment->reason,
                            ))->all()),
                    ]),
                Section::make('Conditions')->columnSpanFull()->columns(4)->schema([
                    TextEntry::make('mileage')->label('Kilométrage')
                        ->state(fn (Contract $record): string => $record->hasUnlimitedMileage()
                            ? 'Illimité'
                            : "{$record->included_km_per_day} km par jour, km supplémentaire ".($record->extra_km_amount?->format() ?? 'non tarifé')),
                    TextEntry::make('fuel')->label('Carburant')
                        ->state(fn (Contract $record): string => 'Même niveau au retour qu\'au départ ; '.(
                            $record->fuel_tank_liters === null || $record->fuel_liter_amount === null
                                ? 'carburant manquant non facturé (réservoir ou prix du litre non renseigné)'
                                : "réservoir {$record->fuel_tank_liters} L, litre {$record->fuel_liter_amount->format()}"
                                    .($record->fuel_service_amount === null ? '' : ", frais de service {$record->fuel_service_amount->format()}")
                        )),
                    TextEntry::make('late_hour_amount')->label('Tarif horaire du retard')->formatStateUsing($money)->placeholder('Non fixé'),
                    TextEntry::make('insurance_excess_amount')->label('Franchise')->formatStateUsing($money)->placeholder('Sans plafond'),
                    TextEntry::make('daily_rate_amount')->label('Tarif journalier (prolongation, retard)')->formatStateUsing($money),
                    TextEntry::make('deposit_expected_amount')->label('Caution prévue')->formatStateUsing($money)->placeholder('À saisir'),
                ]),
                Section::make('Montants figés (HT)')->columnSpanFull()->columns(4)->schema([
                    TextEntry::make('rental_amount')->label('Location')->formatStateUsing($money),
                    TextEntry::make('options_amount')->label('Options')->formatStateUsing($money),
                    TextEntry::make('discount_amount')->label('Remise')->formatStateUsing($money),
                    TextEntry::make('total_amount')->label('Total HT')->formatStateUsing($money),
                ]),
                // Phase 6 : étapes 5 à 8 du retour (P4) : facture, encaissement, caution, clôture.
                Section::make('Facturation et caution')->columnSpanFull()->columns(2)
                    ->visible(fn (Contract $record): bool => $record->status !== ContractStatus::Cancelled)
                    ->schema([
                        TextEntry::make('invoices_list')->label('Factures et avoirs')->listWithLineBreaks()->bulleted()->placeholder('Aucune facture')
                            ->state(fn (Contract $record): array => Invoice::query()->where('contract_id', $record->id)->orderBy('id')->get()
                                ->map(fn (Invoice $invoice): string => ($invoice->number ?? 'Brouillon').' — '.$invoice->type->label().' — '.$invoice->status->label()
                                    .($invoice->status === InvoiceStatus::Draft ? '' : ' — '.$invoice->total_due_amount->format()
                                        .(InvoiceBalance::canReceive($invoice) ? ', reste dû '.InvoiceBalance::remaining($invoice)->format() : '')))->all()),
                        TextEntry::make('deposit_summary')->label('Caution')->listWithLineBreaks()
                            ->state(function (Contract $record): array {
                                $deposit = Deposit::query()->where('contract_id', $record->id)->first();

                                if ($deposit === null) {
                                    return [$record->deposit_expected_amount?->isPositive() ? 'Prévue '.$record->deposit_expected_amount->format().', non reçue' : 'Aucune caution prévue'];
                                }

                                return [
                                    "{$deposit->receipt_number} : reçue {$deposit->amount_received->format()} — {$deposit->status()->label()}",
                                    "Restitué {$deposit->refunded_amount->format()}, retenu {$deposit->retained_amount->format()}, reste {$deposit->remaining()->format()}",
                                ];
                            }),
                    ]),
            ]);
    }
}
