<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Engagements et chiffres clés de l'accueil (D135, lot R2 de docs/plans/site_public_refonte.md) :
 * deux pages à structure fixe, non publiées, dont chaque bloc porte la marque « [À remplacer] »
 * (Q119) : elles ne se publient pas telles quelles. Aucun chiffre n'est écrit ici : les exemples
 * de démonstration restent dans la base de démonstration (D138).
 */
return new class extends Migration
{
    public function up(): void
    {
        $pages = [
            'guarantees' => ['Nos engagements', ['Engagement 1', 'Engagement 2', 'Engagement 3', 'Engagement 4']],
            'figures' => ['Aviator en chiffres', ['Chiffre 1', 'Chiffre 2', 'Chiffre 3', 'Chiffre 4']],
        ];

        foreach ($pages as $key => [$title, $blocks]) {
            if (DB::table('site_pages')->where('key', $key)->exists()) {
                continue;
            }

            DB::table('site_pages')->insert([
                'key' => $key,
                'draft' => json_encode(['title' => $title, 'intro' => null, 'blocks' => array_map(
                    fn (string $block): array => ['title' => $block, 'text' => '[À remplacer]', 'image' => null, 'source' => '[À remplacer]'],
                    $blocks,
                )], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('site_pages')->whereIn('key', ['guarantees', 'figures'])->delete();
    }
};
