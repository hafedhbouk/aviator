<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contenus du site public (avenant D122, lot S1 ; D127, D129).
 *
 * - site_pages : une ligne par page à structure fixe. Le brouillon et la version publiée
 *   sont deux copies complètes (titre, introduction, blocs ordonnés) : une modification ne
 *   change rien au site avant la publication, et la publication est une seule écriture.
 *   Les questions fréquentes sont les blocs de la page « faq ».
 * - site_offers : offres du moment, avec leurs dates (bornes incluses). Contenu seulement :
 *   aucun montant, aucun lien avec les grilles tarifaires (D124).
 *
 * Les brouillons de départ portent la marque « [À remplacer] » (Q119) : une page qui la
 * contient encore ne se publie pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 32)->unique();
            $table->json('draft');
            $table->json('published')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('site_offers', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 120);
            $table->text('text');
            $table->string('image_path', 190)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_published')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_published', 'starts_on', 'ends_on']);
        });

        foreach (self::drafts() as $key => [$title, $blocks]) {
            DB::table('site_pages')->insert([
                'key' => $key,
                'draft' => json_encode([
                    'title' => $title,
                    'intro' => null,
                    'blocks' => array_map(fn (string $block): array => ['title' => $block, 'text' => '[À remplacer]', 'image' => null], $blocks),
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('site_offers');
        Schema::dropIfExists('site_pages');
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    private static function drafts(): array
    {
        return [
            'home' => ['Pourquoi choisir Aviator', ['Quatre agences', 'Sans paiement en ligne', 'Devis avant de réserver']],
            'services' => ['Nos services', ['Location courte durée', 'Location longue durée', 'Entreprises']],
            'about' => ['À propos', ['Notre histoire', 'Nos agences']],
            'faq' => ['Questions fréquentes', ['Quels documents faut-il présenter ?', 'Comment régler la location ?', 'Puis-je annuler ma réservation ?']],
            'legal' => ['Mentions légales', ['Éditeur du site', 'Hébergement', 'Propriété intellectuelle']],
        ];
    }
};
