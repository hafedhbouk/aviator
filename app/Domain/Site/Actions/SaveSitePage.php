<?php

declare(strict_types=1);

namespace App\Domain\Site\Actions;

use App\Domain\Site\SiteContent;
use App\Domain\Site\SiteException;
use App\Domain\Site\SiteImages;
use App\Enums\ContactSubject;
use App\Enums\ServiceIcon;
use App\Enums\SitePageKey;
use App\Models\SitePage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Enregistre le brouillon d'une page du site public (D127). Le site ne change pas avant
 * PublishSitePage.
 *
 * - Super admin seulement (SitePagePolicy).
 * - Structure fixe : titre, introduction, blocs (titre, texte, image si la page en admet),
 *   dans l'ordre reçu ; nombre de blocs limité par page (SitePageKey).
 * - Engagements et chiffres clés (D135) : source interne obligatoire pour chaque bloc ; un
 *   chiffre tient en 20 caractères (« 12 ans », « 4,8 / 5 »).
 * - Services (lot R5) : icône de la liste fixe et sujet du lien « Demander un devis »,
 *   facultatifs ; ignorés sur les autres pages.
 * - Texte simple ; image contrôlée sur son contenu réel, puis redessinée (S7) ; modification journalisée (audit).
 */
final readonly class SaveSitePage
{
    public function __construct(private SiteImages $images) {}

    /**
     * @param  array<string, mixed>  $data  title, intro, blocks
     */
    public function handle(SitePage $page, array $data, User $actor): SitePage
    {
        if (! $actor->can('update', $page)) {
            throw SiteException::notAllowed();
        }

        $content = $this->validated($page->key, $data);

        return DB::transaction(function () use ($page, $content): SitePage {
            $page = SitePage::query()->lockForUpdate()->findOrFail($page->id);
            $previous = SiteContent::fromArray($page->draft)->images();
            $draft = $content->toArray();

            foreach ($draft['blocks'] as $index => $block) {
                $draft['blocks'][$index]['image'] = $this->images->optimize($block['image'], "blocks.{$index}.image");
            }

            $page->fill(['draft' => $draft])->save();
            $this->images->prune($previous);

            return $page;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validated(SitePageKey $key, array $data): SiteContent
    {
        $blocks = [];

        foreach (is_array($data['blocks'] ?? null) ? array_values($data['blocks']) : [] as $block) {
            $block = is_array($block) ? $block : [];
            $blocks[] = [
                'title' => self::text($block['title'] ?? null), 'text' => self::text($block['text'] ?? null), 'image' => $block['image'] ?? null,
                'source' => $key->requiresSource() ? self::text($block['source'] ?? null) : null,
                'icon' => $key->hasServiceCards() ? self::text($block['icon'] ?? null) : null,
                'subject' => $key->hasServiceCards() ? self::text($block['subject'] ?? null) : null,
            ];
        }

        $values = ['title' => self::text($data['title'] ?? null), 'intro' => self::text($data['intro'] ?? null), 'blocks' => $blocks];

        Validator::make($values, [
            'title' => ['required', 'string', 'max:120'],
            'intro' => ['nullable', 'string', 'max:500'],
            'blocks' => ['array', 'max:'.$key->maxBlocks()],
            'blocks.*.title' => ['required', 'string', 'max:'.($key === SitePageKey::Figures ? 20 : 150)],
            'blocks.*.text' => ['required', 'string', 'max:'.($key->requiresSource() ? 120 : 3000)],
            'blocks.*.source' => $key->requiresSource() ? ['required', 'string', 'max:300'] : ['nullable'],
            'blocks.*.icon' => ['nullable', Rule::enum(ServiceIcon::class)],
            'blocks.*.subject' => ['nullable', Rule::enum(ContactSubject::class)],
        ], attributes: [
            'title' => 'titre', 'intro' => 'introduction', 'blocks' => 'blocs',
            'blocks.*.title' => $key === SitePageKey::Figures ? 'chiffre' : 'titre du bloc', 'blocks.*.text' => 'texte du bloc',
            'blocks.*.source' => 'source interne', 'blocks.*.icon' => 'icône', 'blocks.*.subject' => 'sujet du devis',
        ])->validate();

        foreach ($blocks as $index => $block) {
            $blocks[$index]['image'] = $key->allowsImages() ? $this->images->accept($block['image'], "blocks.{$index}.image") : null;
        }

        return SiteContent::fromArray([...$values, 'blocks' => $blocks]);
    }

    private static function text(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim(str_replace("\r\n", "\n", (string) $value));

        return $value === '' ? null : $value;
    }
}
