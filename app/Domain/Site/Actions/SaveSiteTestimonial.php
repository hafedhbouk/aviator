<?php

declare(strict_types=1);

namespace App\Domain\Site\Actions;

use App\Domain\Site\SiteException;
use App\Enums\TestimonialSource;
use App\Models\Agency;
use App\Models\SiteTestimonial;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Crée ou modifie un avis client du site public (D134, lot R6), le publie ou le retire.
 *
 * - Super admin seulement (SiteTestimonialPolicy).
 * - Prénom et initiale du nom seulement ; texte simple, échappé à l'affichage.
 * - Un nouvel avis n'est pas publié. Publier exige la date de l'accord du client ; un avis
 *   publié ne perd pas cette date (il faut d'abord le retirer). Un avis sans accord reste
 *   visible dans l'aperçu du super admin seulement (exemples de démonstration, D138).
 * - Dates de l'avis et de l'accord : pas dans le futur ; modifications journalisées (audit).
 */
final readonly class SaveSiteTestimonial
{
    public const MAX_TEXT = 600;

    /**
     * @param  array<string, mixed>  $data  first_name, last_initial, agency_id, rating, text, reviewed_on, source, consent_on, consent_note
     */
    public function handle(?SiteTestimonial $testimonial, array $data, User $actor): SiteTestimonial
    {
        if (! $actor->can($testimonial === null ? 'create' : 'update', $testimonial ?? SiteTestimonial::class)) {
            throw SiteException::notAllowed();
        }

        $text = fn (string $key): ?string => is_scalar($data[$key] ?? null) && trim((string) $data[$key]) !== ''
            ? trim(str_replace("\r\n", "\n", (string) $data[$key])) : null;
        $today = CarbonImmutable::today()->toDateString();

        $values = Validator::make([
            'first_name' => $text('first_name'),
            'last_initial' => $text('last_initial'),
            'agency_id' => $text('agency_id'),
            'rating' => $text('rating'),
            'text' => $text('text'),
            'reviewed_on' => $text('reviewed_on'),
            'source' => $text('source'),
            'consent_on' => $text('consent_on'),
            'consent_note' => $text('consent_note'),
        ], [
            'first_name' => ['required', 'string', 'max:40'],
            'last_initial' => ['nullable', 'string', 'size:1', 'alpha'],
            'agency_id' => ['nullable', 'integer', Rule::exists(Agency::class, 'id')],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'text' => ['required', 'string', 'min:10', 'max:'.self::MAX_TEXT],
            'reviewed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'source' => ['required', Rule::enum(TestimonialSource::class)],
            'consent_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'consent_note' => ['nullable', 'string', 'max:300'],
        ], [
            'last_initial.size' => 'Saisissez seulement l\'initiale du nom, une lettre.',
            'last_initial.alpha' => 'Saisissez seulement l\'initiale du nom, une lettre.',
        ], [
            'first_name' => 'prénom', 'last_initial' => 'initiale du nom', 'agency_id' => 'agence', 'rating' => 'note',
            'text' => 'texte de l\'avis', 'reviewed_on' => 'date de l\'avis', 'source' => 'origine',
            'consent_on' => 'date de l\'accord', 'consent_note' => 'précision sur l\'accord',
        ])->validate();

        $values['agency_id'] = $values['agency_id'] === null ? null : (int) $values['agency_id'];
        $values['rating'] = $values['rating'] === null ? null : (int) $values['rating'];

        return DB::transaction(function () use ($testimonial, $values): SiteTestimonial {
            $testimonial = $testimonial === null ? new SiteTestimonial(['is_published' => false])
                : SiteTestimonial::query()->lockForUpdate()->findOrFail($testimonial->id);

            if ($testimonial->is_published && $values['consent_on'] === null) {
                throw SiteException::testimonialWithoutConsent();
            }

            $testimonial->fill($values)->save();

            return $testimonial;
        });
    }

    public function setPublished(SiteTestimonial $testimonial, bool $published, User $actor): SiteTestimonial
    {
        if (! $actor->can('update', $testimonial)) {
            throw SiteException::notAllowed();
        }

        return DB::transaction(function () use ($testimonial, $published): SiteTestimonial {
            $testimonial = SiteTestimonial::query()->lockForUpdate()->findOrFail($testimonial->id);

            if ($published && $testimonial->consent_on === null) {
                throw SiteException::testimonialWithoutConsent();
            }

            $testimonial->fill(['is_published' => $published])->save();

            return $testimonial;
        });
    }
}
