<?php

declare(strict_types=1);

namespace App\Domain\Setup\Actions;

use App\Domain\Setup\Exceptions\SetupException;
use App\Models\User;
use App\Models\VehicleCategory;
use App\Support\Files\PublicFiles;
use App\Support\Files\PublicPhotos;
use App\Support\Money\AmountInput;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Crée ou modifie une catégorie de véhicules (A-03), avec les règles suivantes.
 *
 * - Super admin et admin du siège seulement (VehicleCategoryPolicy).
 * - Code de 2 à 16 caractères (majuscules, chiffres, « _ », « - »), unique.
 * - Surcharges facultatives : vide = valeur générale (âge, permis, délai de
 *   préparation : ReservationSettings) ou « non fixé » (caution, kilométrage,
 *   prix du km, franchise). Montants au millime, positifs ou nuls, jamais de float.
 * - Âge minimum de 18 à 99 ans ; ancienneté du permis de 0 à 60 ans ; délai de
 *   préparation de 0 à 1 440 minutes ; kilométrage inclus d'au moins 1 km par jour.
 * - Catalogue public (L-06, D121) : photo PNG, JPEG ou WebP déposée sous
 *   PublicFiles::CATEGORY_DIRECTORY (type réel contrôlé), puis redessinée en WebP réduit, sans
 *   métadonnées (PublicPhotos) ; au plus 8 équipements de 40 caractères, exemples de modèles et présentation courts. L'ancienne photo est
 *   effacée du disque après la validation de la transaction.
 * - Aucune catégorie supprimée (désactivation). Modification journalisée (audit).
 */
final class SaveVehicleCategory
{
    public const MAX_EQUIPMENT = 8;

    private const CATALOGUE = ['photo_path', 'equipment', 'example_models', 'public_description'];

    private const AMOUNTS = [
        'deposit_amount' => 'caution',
        'extra_km_amount' => 'prix du km supplémentaire',
        'insurance_excess_amount' => 'franchise',
        'late_hour_amount' => 'tarif horaire du retard',
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(?VehicleCategory $category, array $data, User $actor): VehicleCategory
    {
        if (! $actor->can($category === null ? 'create' : 'update', $category ?? VehicleCategory::class)) {
            throw SetupException::notAllowed('les catégories de véhicules');
        }

        $values = $this->validated($data, $category);

        return DB::transaction(function () use ($category, $values): VehicleCategory {
            $category ??= new VehicleCategory;
            $replaced = [$category->photo_path];

            if (isset($values['photo_path'])) {
                $replaced[] = $values['photo_path'];
                $values['photo_path'] = $this->optimizedPhoto($values['photo_path']);
            }

            $category->fill($values);
            $category->save();

            // Ancienne photo et original du dépôt, une fois la version redessinée enregistrée.
            foreach (array_unique(array_filter($replaced)) as $path) {
                if ($path !== $category->photo_path && str_starts_with($path, PublicFiles::CATEGORY_DIRECTORY.'/')) {
                    DB::afterCommit(fn () => Storage::disk(PublicFiles::DISK)->delete($path));
                }
            }

            return $category;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(array $data, ?VehicleCategory $category): array
    {
        $text = fn (string $key): ?string => self::text($data[$key] ?? null);

        $values = [
            'code' => ($code = $text('code')) === null ? null : mb_strtoupper($code),
            'name' => $text('name'),
            'description' => $text('description'),
            'example_models' => $text('example_models'),
            'public_description' => $text('public_description'),
            'min_driver_age' => $text('min_driver_age'),
            'min_license_years' => $text('min_license_years'),
            'included_km_per_day' => $text('included_km_per_day'),
            'preparation_buffer_minutes' => $text('preparation_buffer_minutes'),
            'sort_order' => $text('sort_order') ?? '0',
        ];

        $validated = Validator::make($values, [
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_-]{2,16}$/',
                'unique:vehicle_categories,code'.($category !== null ? ','.$category->id : '')],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'example_models' => ['nullable', 'string', 'max:190'],
            'public_description' => ['nullable', 'string', 'max:500'],
            'min_driver_age' => ['nullable', 'integer', 'between:18,99'],
            'min_license_years' => ['nullable', 'integer', 'between:0,60'],
            'included_km_per_day' => ['nullable', 'integer', 'between:1,100000'],
            'preparation_buffer_minutes' => ['nullable', 'integer', 'between:0,1440'],
            'sort_order' => ['integer', 'between:-1000,1000'],
        ], attributes: [
            'code' => 'code',
            'name' => 'nom',
            'example_models' => 'exemples de modèles',
            'public_description' => 'présentation',
            'min_driver_age' => 'âge minimum du conducteur',
            'min_license_years' => 'ancienneté du permis',
            'included_km_per_day' => 'kilométrage inclus par jour',
            'preparation_buffer_minutes' => 'délai de préparation',
        ])->validate();

        foreach (['min_driver_age', 'min_license_years', 'included_km_per_day', 'preparation_buffer_minutes', 'sort_order'] as $key) {
            $validated[$key] = $validated[$key] === null ? null : (int) $validated[$key];
        }

        foreach (self::AMOUNTS as $key => $label) {
            try {
                $validated[$key] = AmountInput::parse($data[$key] ?? null);
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages([$key => "Le champ {$label} : {$exception->getMessage()}"]);
            }
        }

        $validated['equipment'] = $this->equipment($data['equipment'] ?? null);
        $validated['photo_path'] = $this->photoPath($data['photo_path'] ?? null);
        $validated['is_active'] = (bool) ($data['is_active'] ?? true);

        // Contenus du catalogue absents de la saisie : inchangés (formulaires partiels).
        foreach (self::CATALOGUE as $key) {
            if (! array_key_exists($key, $data)) {
                unset($validated[$key]);
            }
        }

        return $validated;
    }

    /**
     * Équipements affichés sur le catalogue : libellés courts, sans doublon, dans l'ordre saisi.
     *
     * @return list<string>|null
     */
    private function equipment(mixed $value): ?array
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        if (! is_array($value)) {
            throw ValidationException::withMessages(['equipment' => 'Les équipements sont une liste de libellés.']);
        }

        $items = [];

        foreach ($value as $item) {
            $label = self::text($item);

            if ($label === null) {
                continue;
            }

            if (mb_strlen($label) > 40) {
                throw ValidationException::withMessages(['equipment' => 'Chaque équipement fait au plus 40 caractères.']);
            }

            if (! in_array(mb_strtolower($label), array_map(mb_strtolower(...), $items), true)) {
                $items[] = $label;
            }
        }

        if (count($items) > self::MAX_EQUIPMENT) {
            throw ValidationException::withMessages(['equipment' => 'Au plus '.self::MAX_EQUIPMENT.' équipements.']);
        }

        return $items === [] ? null : $items;
    }

    private function photoPath(mixed $value): ?string
    {
        // Filament transmet un fichier unique sous forme de tableau selon la version.
        if (is_array($value)) {
            $value = array_values($value)[0] ?? null;
        }

        $path = self::text($value);

        if ($path === null) {
            return null;
        }

        if (! PublicFiles::isStoredImage($path, PublicFiles::CATEGORY_DIRECTORY)) {
            throw ValidationException::withMessages(['photo_path' => 'La photo doit être une image PNG, JPEG ou WebP déposée par ce formulaire.']);
        }

        return $path;
    }

    private function optimizedPhoto(string $path): string
    {
        try {
            return app(PublicPhotos::class)->optimize($path);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['photo_path' => 'Photo illisible ou trop grande : choisissez une image de 40 millions de pixels au plus.']);
        }
    }

    private static function text(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
