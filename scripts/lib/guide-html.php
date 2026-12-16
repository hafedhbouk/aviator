<?php

declare(strict_types=1);

/*
 * Guide utilisateur Markdown → page HTML imprimable (D105), utilisée par
 * scripts/guides-pdf.sh sur le poste. Usage : php guide-html.php <guide.md> <sortie.html>
 *
 * Conversion par league/commonmark (déjà installé avec Laravel), en GitHub Flavored
 * Markdown (tableaux). Chaque titre reçoit l'ancre que GitHub lui donne, pour que le
 * sommaire fonctionne aussi dans le PDF. Les images restent relatives au dossier du guide
 * (<base>). Les commentaires HTML (blocs vérifiés par les tests) ne sont pas affichés.
 */

use League\CommonMark\GithubFlavoredMarkdownConverter;

require __DIR__.'/../../vendor/autoload.php';

[$script, $source, $target] = array_pad($argv, 3, null);

if (! is_string($source) || ! is_string($target) || ! is_file($source)) {
    fwrite(STDERR, "Usage : php guide-html.php <guide.md> <sortie.html>\n");
    exit(1);
}

$markdown = (string) file_get_contents($source);
$html = (new GithubFlavoredMarkdownConverter(['html_input' => 'allow']))->convert($markdown)->getContent();

// Ancres des titres, calculées comme GitHub (voir tests/Feature/Docs/UserGuidesTest.php).
$html = (string) preg_replace_callback('/<h([1-3])>(.*?)<\/h\1>/s', function (array $match): string {
    $text = html_entity_decode(strip_tags($match[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $slug = (string) preg_replace('/\s/u', '-', (string) preg_replace('/[^\p{L}\p{N}\s-]/u', '', mb_strtolower($text)));

    return '<h'.$match[1].' id="'.htmlspecialchars($slug, ENT_QUOTES).'">'.$match[2].'</h'.$match[1].'>';
}, $html);

$title = preg_match('/^# (.+)$/m', $markdown, $heading) === 1 ? $heading[1] : basename($source);
$base = 'file:///'.ltrim(str_replace('\\', '/', (string) realpath(dirname($source))), '/').'/';

// « <!-- une-page --> » : mise en page serrée, pour un guide à remettre sur une seule feuille.
$compact = str_contains($markdown, '<!-- une-page -->')
    ? '@page { margin: 12mm 14mm; } body { font-size: 9.5pt; line-height: 1.32; } h2 { font-size: 12pt; margin: 8pt 0 3pt; padding-top: 3pt; } p, ol, ul { margin: 3pt 0; }'
    : '';

$page = <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>{$title}</title>
<base href="{$base}">
<style>
  @page { size: A4; margin: 18mm 16mm; }
  body { font-family: "Segoe UI", Arial, sans-serif; font-size: 10.5pt; line-height: 1.45; color: #111; }
  h1 { font-size: 20pt; margin: 0 0 6pt; }
  h2 { font-size: 14pt; margin: 18pt 0 6pt; padding-top: 4pt; border-top: 1px solid #bbb; break-after: avoid; }
  h3 { font-size: 11.5pt; margin: 12pt 0 4pt; break-after: avoid; }
  img { max-width: 100%; border: 1px solid #ccc; margin: 6pt 0; break-inside: avoid; }
  table { border-collapse: collapse; width: 100%; font-size: 9.5pt; break-inside: auto; }
  th, td { border: 1px solid #bbb; padding: 3pt 5pt; text-align: left; vertical-align: top; }
  tr { break-inside: avoid; }
  code { font-family: Consolas, monospace; font-size: 9.5pt; }
  a { color: #0b5d63; text-decoration: none; }
  hr { display: none; }
  {$compact}
</style>
</head>
<body>
{$html}
</body>
</html>
HTML;

file_put_contents($target, $page);
