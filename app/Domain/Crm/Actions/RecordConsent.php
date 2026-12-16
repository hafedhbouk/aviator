<?php

declare(strict_types=1);

namespace App\Domain\Crm\Actions;

use App\Domain\Crm\CustomerRecordAccess;
use App\Domain\Crm\Exceptions\CrmException;
use App\Models\Customer;
use App\Models\CustomerConsent;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Consentement d'un client aux messages commerciaux (K-07, D66) : notification push
 * seulement (ni SMS ni e-mail commercial, hors périmètre). Ajout seul : une nouvelle
 * entrée remplace la précédente, l'historique reste. Tout profil qui a accès à la fiche
 * (D60) ; source « comptoir » depuis le back-office ; « espace client » quand le titulaire du
 * compte rattaché le donne ou le retire lui-même (L-03, lot L4 de la phase 11).
 */
final class RecordConsent
{
    public function __construct(private readonly CustomerRecordAccess $records) {}

    public function handle(Customer $customer, bool $granted, User $actor, string $source = 'counter'): CustomerConsent
    {
        if (! $this->records->allows($actor, $customer)) {
            throw CrmException::notAllowed('cette fiche client');
        }

        if (! array_key_exists($source, CustomerConsent::SOURCES)) {
            throw new \InvalidArgumentException("Source de consentement inconnue : {$source}.");
        }

        $current = self::current($customer);

        if ($current !== null && $current->granted === $granted) {
            throw CrmException::consentUnchanged($granted);
        }

        return CustomerConsent::query()->create([
            'customer_id' => $customer->id,
            'channel' => CustomerConsent::CHANNEL_PUSH,
            'granted' => $granted,
            'recorded_at' => CarbonImmutable::now(),
            'source' => $source,
            'recorded_by' => $actor->id,
        ]);
    }

    /**
     * Choix du client dans son espace (L-03) : daté, sans auteur du back-office ; rien n'est
     * écrit si le choix ne change pas.
     */
    public function fromPortal(Customer $customer, bool $granted): ?CustomerConsent
    {
        $current = self::current($customer);

        if (($current->granted ?? false) === $granted && ($current !== null || ! $granted)) {
            return null;
        }

        return CustomerConsent::query()->create([
            'customer_id' => $customer->id,
            'channel' => CustomerConsent::CHANNEL_PUSH,
            'granted' => $granted,
            'recorded_at' => CarbonImmutable::now(),
            'source' => 'customer_portal',
            'recorded_by' => null,
        ]);
    }

    /**
     * Consentement en vigueur : la dernière entrée ; null = jamais recueilli (non consenti).
     */
    public static function current(Customer $customer): ?CustomerConsent
    {
        return CustomerConsent::query()
            ->where('customer_id', $customer->id)
            ->where('channel', CustomerConsent::CHANNEL_PUSH)
            ->latest('recorded_at')->latest('id')
            ->first();
    }
}
