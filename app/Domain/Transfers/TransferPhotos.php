<?php

declare(strict_types=1);

namespace App\Domain\Transfers;

use App\Models\Transfer;
use App\Models\TransferPhoto;
use App\Models\User;
use App\Settings\InspectionSettings;
use App\Support\Files\ImageReencoder;
use App\Support\Files\PrivateFiles;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Photos du véhicule au départ ou à l'arrivée d'un transfert (lot E7) : mêmes contrôles que
 * les photos d'état des lieux (dépôt temporaire du disque privé, 8 Mo, nombre maximal réglé,
 * image réencodée sans métadonnées).
 */
final class TransferPhotos
{
    public const MAX_UPLOAD_BYTES = 8 * 1024 * 1024;

    public function __construct(
        private readonly ImageReencoder $images,
        private readonly InspectionSettings $settings,
    ) {}

    /**
     * @param  list<mixed>  $uploads  chemins du dépôt temporaire (Filament)
     * @return list<TransferPhoto>
     */
    public function attach(Transfer $transfer, string $stage, array $uploads, User $actor): array
    {
        $uploads = array_values(array_filter($uploads, fn (mixed $path): bool => is_string($path) && $path !== ''));

        if ($uploads === []) {
            return [];
        }

        if (count($uploads) > $this->settings->max_photos) {
            throw ValidationException::withMessages(['photos' => "{$this->settings->max_photos} photos au plus."]);
        }

        $disk = Storage::disk(PrivateFiles::DISK);
        $photos = [];

        foreach ($uploads as $uploaded) {
            if (! str_starts_with($uploaded, PrivateFiles::UPLOAD_DIRECTORY.'/') || str_contains($uploaded, '..')
                || str_contains($uploaded, '\\') || str_contains($uploaded, "\0") || ! $disk->exists($uploaded)) {
                throw ValidationException::withMessages(['photos' => 'Photo introuvable : prenez-la de nouveau.']);
            }

            if ($disk->size($uploaded) > self::MAX_UPLOAD_BYTES) {
                $disk->delete($uploaded);

                throw ValidationException::withMessages(['photos' => 'Photo trop volumineuse : 8 Mo au plus.']);
            }

            try {
                $image = $this->images->photo((string) $disk->get($uploaded));
            } finally {
                $disk->delete($uploaded);
            }

            $path = "transfers/{$transfer->id}/".Str::uuid()->toString().'.jpg';
            $disk->put($path, $image['bytes']);

            $photos[] = TransferPhoto::query()->create([
                'transfer_id' => $transfer->id,
                'stage' => $stage,
                'path' => $path,
                'size_bytes' => strlen($image['bytes']),
                'sha256' => hash('sha256', $image['bytes']),
                'width' => $image['width'],
                'height' => $image['height'],
                'created_by' => $actor->id,
            ]);
        }

        return $photos;
    }
}
