<?php

/*
 * Icônes provisoires de la PWA (plan de la phase 9, §0 point 3, D85) : monogramme « A »
 * blanc sur `marine-900`, couleurs lues dans les tokens (resources/css/aviator-theme.css).
 * À remplacer par les icônes tirées du logo quand la charte sera livrée : il suffit de
 * remplacer les fichiers de public/images/pwa, sans code.
 *
 * Usage : php scripts/generate-pwa-icons.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root.'/resources/css/aviator-theme.css');

if ($css === false) {
    fwrite(STDERR, "Tokens illisibles.\n");
    exit(1);
}

function token(string $css, string $name): array
{
    if (preg_match('/--color-'.preg_quote($name, '/').':\s*#([0-9A-Fa-f]{6})\s*;/', $css, $m) !== 1) {
        fwrite(STDERR, "Token introuvable : {$name}\n");
        exit(1);
    }

    return array_map('hexdec', str_split($m[1], 2));
}

$background = token($css, 'marine-900');
$accent = token($css, 'lagon');

$out = $root.'/public/images/pwa';
if (! is_dir($out) && ! mkdir($out, 0775, true)) {
    exit(1);
}

/**
 * @param  float  $scale  part du côté occupée par le monogramme (zone sûre des icônes « maskable » : 0,8)
 */
function icon(int $size, float $scale, array $background, array $accent, string $path): void
{
    $factor = 4; // suréchantillonnage pour des bords lisses
    $big = $size * $factor;
    $image = imagecreatetruecolor($big, $big);
    $bg = imagecolorallocate($image, ...$background);
    $white = imagecolorallocate($image, 255, 255, 255);
    $lagon = imagecolorallocate($image, ...$accent);
    imagefill($image, 0, 0, $bg);

    $box = $big * $scale * 0.62;
    $cx = $big / 2;
    $top = ($big - $box) / 2;
    $bottom = $top + $box;
    $half = $box * 0.46;
    $stroke = $box * 0.2;

    // Jambes du « A » : deux trapèzes qui se rejoignent au sommet.
    imagefilledpolygon($image, [
        $cx - $stroke * 0.55, $top,
        $cx + $stroke * 0.55, $top,
        $cx - $half + $stroke, $bottom,
        $cx - $half, $bottom,
    ], $white);
    imagefilledpolygon($image, [
        $cx - $stroke * 0.55, $top,
        $cx + $stroke * 0.55, $top,
        $cx + $half, $bottom,
        $cx + $half - $stroke, $bottom,
    ], $white);
    // Barre transversale, à la couleur d'accent.
    $barY = $top + $box * 0.62;
    imagefilledrectangle($image, (int) ($cx - $half * 0.4), (int) $barY, (int) ($cx + $half * 0.4), (int) ($barY + $stroke * 0.75), $lagon);

    $final = imagecreatetruecolor($size, $size);
    imagecopyresampled($final, $image, 0, 0, 0, 0, $size, $size, $big, $big);
    imagepng($final, $path, 9);
    echo "Écrit : {$path}\n";
}

icon(192, 1.0, $background, $accent, $out.'/icon-192.png');
icon(512, 1.0, $background, $accent, $out.'/icon-512.png');
icon(512, 0.8, $background, $accent, $out.'/icon-maskable-512.png');
icon(180, 1.0, $background, $accent, $out.'/apple-touch-icon.png');
