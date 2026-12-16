<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Profile;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Rentals\RentalDocument;
use App\Enums\CustomerDocumentSlot;
use App\Enums\CustomerDocumentStatus;
use App\Enums\CustomerDocumentType;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerDocument;
use App\Support\Files\ImageReencoder;
use App\Support\Files\PrivateFiles;
use App\Support\Ui\Format;
use App\Support\Ui\Tone;
use finfo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * « Mes documents » (C-Compte, L-04, D118, lot L5 de la phase 11) : le client envoie la photo
 * (ou le PDF) de son permis et de sa pièce d'identité ; l'agence les vérifie avant le départ.
 *
 * - Contrôle sur le contenu réel, jamais sur le nom ni le type annoncé : JPEG, PNG, WebP ou
 *   PDF, 10 Mo au plus (PrivateFiles::MAX_BYTES).
 * - Photo redessinée puis réécrite en JPEG (ImageReencoder, D44) : métadonnées et position
 *   GPS effacées, plus grand côté à 1 600 px. PDF gardé tel quel, téléchargé, jamais affiché.
 * - Disque privé, nom aléatoire ; servi au seul titulaire (portée CustomerOwned) et, côté
 *   back-office, à qui peut ouvrir la fiche (CustomerRecordAccess).
 * - Une nouvelle pièce remplace celle du même emplacement encore en vérification ; les pièces
 *   vérifiées ou refusées restent (historique de l'agence). Rien n'est recopié sur la fiche.
 * - Compte sans fiche : pas d'envoi (comme les conducteurs, lot L4) ; la fiche naît à la
 *   première réservation ou au rattachement.
 */
final class MyDocuments
{
    public const FIELD_FILE = 'fichier';

    public const FIELD_TYPE = 'type';

    public const DIRECTORY = 'customer-documents';

    /** Pièce vérifiée qui expire dans ce délai : « ▲ Expire le … » et « Mettre à jour ». */
    public const EXPIRY_WARNING_DAYS = 60;

    /** Types réels acceptés : images ré-encodées, PDF conservé. */
    private const IMAGES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(
        private readonly CustomerPortal $portal,
        private readonly MyProfile $profile,
        private readonly ImageReencoder $images,
    ) {}

    /**
     * Les deux emplacements de C-Compte, dans l'ordre de la maquette.
     *
     * @return list<DocumentCard>
     */
    public function cards(): array
    {
        return array_map(fn (CustomerDocumentSlot $slot): DocumentCard => $this->card($slot), CustomerDocumentSlot::cases());
    }

    /** État d'un emplacement : dernière pièce envoyée, quel que soit son statut. */
    public function card(CustomerDocumentSlot $slot): DocumentCard
    {
        $latest = $this->latest($slot);

        if ($latest === null) {
            return new DocumentCard($slot, null, null, Tone::Neutral, '○', 'Non envoyée', 'Envoyer', null);
        }

        $type = $latest->type->label();

        if ($latest->status === CustomerDocumentStatus::Sent) {
            return new DocumentCard($slot, $latest->ulid, $type, Tone::Info, '◷', 'Envoyée · en vérification', 'Voir', null);
        }

        if ($latest->status === CustomerDocumentStatus::Rejected) {
            return new DocumentCard($slot, $latest->ulid, $type, Tone::Danger, '✕', 'Refusée · à renvoyer', 'Mettre à jour', $latest->rejection_reason);
        }

        $until = $latest->valid_until;
        $today = MyProfile::today();

        return match (true) {
            $until === null => new DocumentCard($slot, $latest->ulid, $type, Tone::Success, '●', 'Vérifiée', 'Voir', null),
            $until->lessThan($today) => new DocumentCard($slot, $latest->ulid, $type, Tone::Danger, '✕', 'Expirée le '.Format::date($until), 'Mettre à jour', null),
            $until->lessThanOrEqualTo($today->addDays(self::EXPIRY_WARNING_DAYS)) => new DocumentCard($slot, $latest->ulid, $type, Tone::Warning, '▲', 'Expire le '.Format::date($until), 'Mettre à jour', null),
            default => new DocumentCard($slot, $latest->ulid, $type, Tone::Success, '●', 'Vérifiée · valable jusqu\'en '.$until->format('m/Y'), 'Voir', null),
        };
    }

    /** Le compte peut envoyer des pièces : il a une fiche active. */
    public function canSend(CustomerAccount $account): bool
    {
        return $this->profile->customer($account) !== null;
    }

    /**
     * Enregistre une pièce « Envoyée ». `$bytes` : contenu du fichier reçu, null s'il manque
     * (ou si le serveur l'a refusé avant l'application, taille du formulaire dépassée).
     *
     * @throws ValidationException type de pièce ou fichier refusé
     */
    public function send(CustomerAccount $account, CustomerDocumentSlot $slot, ?string $type, ?string $bytes): CustomerDocument
    {
        $customer = $this->profile->customer($account);

        if ($customer === null) {
            throw ValidationException::withMessages([self::FIELD_FILE => 'Votre fiche client n\'existe pas encore : envoyez vos pièces après votre première réservation.']);
        }

        $documentType = $this->type($slot, $type);
        [$content, $extension] = $this->prepare($bytes);

        $disk = Storage::disk(PrivateFiles::DISK);
        $path = self::DIRECTORY.'/'.$customer->id.'/'.Str::uuid()->toString().'.'.$extension;
        $disk->put($path, $content);

        try {
            [$document, $replaced] = DB::transaction(function () use ($customer, $account, $slot, $documentType, $path): array {
                // Verrou de la fiche : deux envois simultanés du même emplacement ne laissent
                // qu'une pièce en vérification.
                Customer::query()->withoutGlobalScopes()->whereKey($customer->id)->lockForUpdate()->first();

                $pending = CustomerDocument::query()
                    ->where('customer_id', $customer->id)
                    ->where('status', CustomerDocumentStatus::Sent->value)
                    ->whereIn('type', array_map(fn (CustomerDocumentType $t): string => $t->value, $slot->types()))
                    ->get();

                $pending->each(fn (CustomerDocument $old): ?bool => $old->delete());

                $document = CustomerDocument::query()->create([
                    'customer_id' => $customer->id,
                    'customer_account_id' => $account->id,
                    'type' => $documentType,
                    'file_path' => $path,
                    'status' => CustomerDocumentStatus::Sent,
                ]);

                return [$document, $pending->pluck('file_path')->all()];
            });
        } catch (Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }

        $disk->delete($replaced);

        return $document;
    }

    /** Fichier d'une pièce du client connecté ; null pour toute autre adresse (404). */
    public function file(string $publicId): ?RentalDocument
    {
        $document = $this->portal->owned(CustomerDocument::class)->where('ulid', strtolower($publicId))->first();

        return $document === null ? null : new RentalDocument(Str::slug($document->type->label()), path: $document->file_path);
    }

    private function latest(CustomerDocumentSlot $slot): ?CustomerDocument
    {
        return $this->portal->owned(CustomerDocument::class)
            ->whereIn('type', array_map(fn (CustomerDocumentType $t): string => $t->value, $slot->types()))
            ->latest('id')
            ->first();
    }

    private function type(CustomerDocumentSlot $slot, ?string $type): CustomerDocumentType
    {
        $types = $slot->types();

        if (count($types) === 1) {
            return $types[0];
        }

        $chosen = CustomerDocumentType::tryFrom((string) $type);

        if ($chosen === null || ! in_array($chosen, $types, true)) {
            throw ValidationException::withMessages([self::FIELD_TYPE => 'Choisissez le type de pièce.']);
        }

        return $chosen;
    }

    /**
     * Contenu à enregistrer et son extension, après contrôle du contenu réel.
     *
     * @return array{0: string, 1: string}
     */
    private function prepare(?string $bytes): array
    {
        if ($bytes === null || $bytes === '') {
            throw ValidationException::withMessages([self::FIELD_FILE => 'Choisissez une photo ou un PDF de 10 Mo au plus.']);
        }

        if (strlen($bytes) > PrivateFiles::MAX_BYTES) {
            throw ValidationException::withMessages([self::FIELD_FILE => 'Fichier trop volumineux : 10 Mo au plus.']);
        }

        $type = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);

        if ($type === 'application/pdf' && str_starts_with($bytes, '%PDF-')) {
            return [$bytes, 'pdf'];
        }

        if (in_array($type, self::IMAGES, true)) {
            try {
                return [$this->images->photo($bytes)['bytes'], 'jpg'];
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages([self::FIELD_FILE => $exception->getMessage()]);
            }
        }

        throw ValidationException::withMessages([self::FIELD_FILE => 'Format refusé : photo (JPEG, PNG, WebP) ou PDF seulement.']);
    }
}
