<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Enums\ContractStatus;
use App\Enums\CustomerAccountStatus;
use App\Enums\InvoiceType;
use App\Enums\ReservationStatus;
use App\Models\Contract;
use App\Models\CustomerAccount;
use App\Models\CustomerReminder;
use App\Models\Deposit;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Notifications\Client\RentalNoticeNotification;
use App\Settings\OnlineSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Avis de location aux comptes en ligne de la fiche (L-20, D120) : facture émise, caution
 * restituée (appelés par IssueInvoice et DepositDesk::refund), rappels de la veille du départ
 * et du retour (tâche planifiée). Fiche sans compte actif : rien. Les réservations et contrats
 * du comptoir sont rappelés aussi : le client a un compte, l'avis le concerne.
 * Le push suit le choix du client (CustomerPushPreferences) ; le centre reçoit tout.
 */
final class CustomerRentalNotices
{
    public const KIND_DEPARTURE = 'departure';

    public const KIND_RETURN = 'return';

    public function __construct(private readonly OnlineSettings $settings) {}

    /** @return int nombre de comptes prévenus */
    public function invoiceIssued(Invoice $invoice): int
    {
        if ($invoice->type === InvoiceType::CreditNote) {
            return 0;
        }

        return $this->send($invoice->customer_id, RentalNoticeNotification::INVOICE_AVAILABLE, (string) $invoice->number);
    }

    /** @return int nombre de comptes prévenus */
    public function depositRefunded(Deposit $deposit): int
    {
        $number = Contract::query()->withoutGlobalScopes()->whereKey($deposit->contract_id)->value('number');

        return $this->send($deposit->customer_id, RentalNoticeNotification::DEPOSIT_REFUNDED, (string) $number);
    }

    /**
     * Rappels de la veille : départs (réservations confirmées) et retours (contrats en cours)
     * de demain, une fois par document et par compte, à partir de l'heure réglée (Q122).
     * Lancée toutes les heures : une heure manquée par le planificateur est rattrapée.
     *
     * @return int nombre de rappels envoyés
     */
    public function remindTomorrow(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        if (! $this->settings->enabled || $now->hour < $this->settings->reminder_hour) {
            return 0;
        }

        $from = $now->addDay()->startOfDay();
        $to = $from->addDay();
        $sent = 0;

        $reservations = Reservation::query()->withoutGlobalScopes()
            ->where('status', ReservationStatus::Confirmed->value)
            ->where('starts_at', '>=', $from)->where('starts_at', '<', $to)
            ->get(['id', 'number', 'customer_id']);

        foreach ($reservations as $reservation) {
            $sent += $this->remind($reservation->customer_id, self::KIND_DEPARTURE, $reservation->id, RentalNoticeNotification::DEPARTURE_REMINDER, $reservation->number, $now);
        }

        $contracts = Contract::query()->withoutGlobalScopes()
            ->where('status', ContractStatus::Active->value)
            ->where('ends_at', '>=', $from)->where('ends_at', '<', $to)
            ->get(['id', 'number', 'customer_id']);

        foreach ($contracts as $contract) {
            $sent += $this->remind($contract->customer_id, self::KIND_RETURN, $contract->id, RentalNoticeNotification::RETURN_REMINDER, $contract->number, $now);
        }

        return $sent;
    }

    private function remind(int $customerId, string $kind, int $subjectId, string $event, string $number, CarbonImmutable $now): int
    {
        $sent = 0;

        foreach ($this->accounts($customerId) as $account) {
            // Ligne unique (kind, document, compte) : posée avant l'envoi, jamais deux rappels.
            $inserted = CustomerReminder::query()->insertOrIgnore([
                'customer_account_id' => $account->id, 'kind' => $kind, 'subject_id' => $subjectId, 'sent_at' => $now,
            ]);

            if ($inserted === 1) {
                $account->notify(new RentalNoticeNotification($event, $number));
                $sent++;
            }
        }

        return $sent;
    }

    private function send(int $customerId, string $event, string $number): int
    {
        $accounts = $this->accounts($customerId);

        foreach ($accounts as $account) {
            $account->notify(new RentalNoticeNotification($event, $number));
        }

        return $accounts->count();
    }

    /**
     * @return Collection<int, CustomerAccount>
     */
    private function accounts(int $customerId): Collection
    {
        return CustomerAccount::query()
            ->where('customer_id', $customerId)
            ->where('status', CustomerAccountStatus::Active->value)
            ->orderBy('id')->get()->toBase();
    }
}
