<?php

namespace App\Filament\Resources\ApprovalRequests\Schemas;

use App\Domain\Crm\CustomerRiskGate;
use App\Enums\ApprovalType;
use App\Enums\ReservationStatus;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\CustomerRecommendations\CustomerRecommendationResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Deposits\DepositResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Filament\Resources\Transfers\TransferResource;
use App\Models\ApprovalRequest;
use App\Models\Contract;
use App\Models\ContractExtension;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\Reservation;
use App\Models\Transfer;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Contexte d'une demande (P5, étape 4) : document, client et son niveau de
 * recommandation, historique de ses locations dans le réseau, données figées de la
 * demande (montant, pourcentage, seuil), motif saisi ; puis la décision. Retenue sur
 * caution : caution, montants figés, facture de frais et justificatif (F-04, C37).
 */
class ApprovalRequestInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $at = fn ($state): string => $state?->timezone((string) config('app.timezone'))->format('d/m/Y H:i') ?? '—';
        $dt = fn ($state): string => is_string($state) ? Money::of($state)->format() : '—';
        $discount = fn (ApprovalRequest $record): bool => $record->type === ApprovalType::Discount;
        $retention = fn (ApprovalRequest $record): bool => $record->type === ApprovalType::Retention;
        $transfer = fn (ApprovalRequest $record): bool => $record->type === ApprovalType::Transfer;
        $date = fn ($state): string => is_string($state) ? CarbonImmutable::parse($state)->timezone((string) config('app.timezone'))->format('d/m/Y H:i') : '—';

        return $schema
            ->components([
                Section::make('Remise demandée')->columnSpanFull()->columns(['default' => 2, 'lg' => 4])->visible($discount)->schema([
                    TextEntry::make('payload.subtotal_amount')->label('Montant avant remise HT')->formatStateUsing($dt),
                    TextEntry::make('payload.discount_amount')->label('Remise HT')->formatStateUsing($dt),
                    TextEntry::make('payload.discount_percent')->label('Remise')
                        ->formatStateUsing(fn ($state): string => is_string($state) ? str_replace('.', ',', $state).' %' : '—'),
                    TextEntry::make('payload.threshold_percent')->label('Seuil sans approbation')
                        ->formatStateUsing(fn ($state): string => is_string($state) ? $state.' %' : '—'),
                    TextEntry::make('payload.total_excluding_tax')->label('Total HT après remise')->formatStateUsing($dt),
                ]),
                Section::make('Retenue demandée')->columnSpanFull()->columns(['default' => 2, 'lg' => 3])->visible($retention)->schema([
                    TextEntry::make('payload.retention_amount')->label('Retenue demandée')->formatStateUsing($dt)->weight('bold'),
                    TextEntry::make('payload.deposit_amount')->label('Caution reçue')->formatStateUsing($dt),
                    TextEntry::make('payload.remaining_amount')->label('Reste disponible')->formatStateUsing($dt),
                    TextEntry::make('payload.deposit_receipt')->label('Reçu de caution')
                        ->url(fn (ApprovalRequest $record): ?string => $record->subject instanceof Deposit
                            ? DepositResource::getUrl('view', ['record' => $record->subject_id]) : null),
                    TextEntry::make('payload.invoice_number')->label('Facture des frais')->placeholder('—')
                        ->url(fn (ApprovalRequest $record): ?string => is_int($record->payload['invoice_id'] ?? null)
                            ? InvoiceResource::getUrl('view', ['record' => $record->payload['invoice_id']]) : null),
                    TextEntry::make('justification')->label('Justificatif')
                        ->state(fn (ApprovalRequest $record): string => is_string($record->payload['file_path'] ?? null) ? 'Ouvrir le justificatif' : 'Aucun')
                        ->url(fn (ApprovalRequest $record): ?string => is_string($record->payload['file_path'] ?? null)
                            ? route('filament.admin.private-files.approval-file', ['approval' => $record->id]) : null, shouldOpenInNewTab: true)
                        ->color('primary'),
                ]),
                // Transfert entre agences (lot E7) : données figées de la demande.
                Section::make('Transfert demandé')->columnSpanFull()->columns(['default' => 2, 'lg' => 5])->visible($transfer)->schema([
                    TextEntry::make('payload.vehicle')->label('Véhicule')->placeholder('—'),
                    TextEntry::make('payload.from_agency')->label('De l’agence')->placeholder('—'),
                    TextEntry::make('payload.to_agency')->label('Vers l’agence')->placeholder('—'),
                    TextEntry::make('payload.needed_on')->label('Souhaité pour le')->placeholder('—'),
                    TextEntry::make('payload.distance_km')->label('Distance prévue')
                        ->formatStateUsing(fn ($state): string => is_numeric($state) ? $state.' km' : '—'),
                ]),
                // Type, état et agence : titre et sous-titre de la page (C37).
                Section::make('Demande')->columnSpanFull()->columns(['default' => 2, 'lg' => 4])->schema([
                    TextEntry::make('requester.name')->label('Demandeur'),
                    TextEntry::make('created_at')->label('Demandée le')->formatStateUsing($at),
                    TextEntry::make('payload.document_number')->label(fn (ApprovalRequest $record): string => $record->type === ApprovalType::Blacklist ? 'Contrat concerné' : 'Document')->placeholder('—')
                        ->url(fn (ApprovalRequest $record): ?string => match (true) {
                            $record->subject instanceof Reservation => ReservationResource::getUrl('view', ['record' => $record->subject_id]),
                            $record->subject instanceof Contract => ContractResource::getUrl('view', ['record' => $record->subject_id]),
                            $record->subject instanceof ContractExtension => ContractResource::getUrl('view', ['record' => $record->subject->contract_id]),
                            $record->subject instanceof Deposit => ContractResource::getUrl('view', ['record' => $record->subject->contract_id]),
                            $record->subject instanceof Transfer => TransferResource::getUrl('view', ['record' => $record->subject_id]),
                            default => null,
                        }),
                    TextEntry::make('payload.starts_at')->label('Départ')->formatStateUsing($date)
                        ->visible(fn (ApprovalRequest $record): bool => is_string($record->payload['starts_at'] ?? null)),
                    TextEntry::make('payload.ends_at')->label('Retour')->formatStateUsing($date)
                        ->visible(fn (ApprovalRequest $record): bool => is_string($record->payload['ends_at'] ?? null)),
                    TextEntry::make('reason')->label('Motif du demandeur')->columnSpanFull(),
                ]),
                Section::make('Client')->columnSpanFull()->hidden($transfer)->columns(['default' => 2, 'lg' => 3])->schema([
                    TextEntry::make('customer_name')->label('Client')
                        ->state(fn (ApprovalRequest $record): string => self::customer($record)?->displayName() ?? '—')
                        ->url(fn (ApprovalRequest $record): ?string => $record->subject instanceof Customer && CustomerRecommendationResource::canOpen($record->subject)
                            ? CustomerResource::getUrl('view', ['record' => $record->subject_id]) : null),
                    TextEntry::make('customer_level')->label('Recommandation')
                        ->state(fn (ApprovalRequest $record): string => ($customer = self::customer($record)) === null
                            ? '—' : (app(CustomerRiskGate::class)->levelOf($customer)?->label() ?? 'Aucune')),
                    TextEntry::make('customer_history')->label('Locations dans le réseau')
                        ->state(fn (ApprovalRequest $record): string => ($customer = self::customer($record)) === null ? '—' : (string) Reservation::query()->withoutGlobalScopes()
                            ->where('customer_id', $customer->id)
                            ->whereIn('status', [ReservationStatus::Confirmed->value, ReservationStatus::Converted->value])
                            ->count().' réservation(s) confirmée(s) ou convertie(s)'),
                ]),
                Section::make('Décision')->columnSpanFull()->columns(['default' => 2, 'lg' => 3])
                    ->visible(fn (ApprovalRequest $record): bool => ! $record->isPending())
                    ->schema([
                        TextEntry::make('decider.name')->label('Par')->placeholder('Annulation automatique'),
                        TextEntry::make('decided_at')->label('Le')->formatStateUsing($at),
                        TextEntry::make('comment')->label('Commentaire')->placeholder('—'),
                    ]),
            ]);
    }

    private static function customer(ApprovalRequest $record): ?Customer
    {
        $subject = $record->subject;

        if ($subject instanceof ContractExtension) {
            $subject = Contract::query()->withoutGlobalScopes()->find($subject->contract_id);
        }

        if ($subject instanceof Customer) {
            return $subject;
        }

        return $subject instanceof Reservation || $subject instanceof Contract || $subject instanceof Deposit
            ? Customer::query()->withoutGlobalScopes()->find($subject->customer_id)
            : null;
    }
}
