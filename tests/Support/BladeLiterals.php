<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Découpe une vue Blade pour repérer le texte affiché écrit en dur (L-24, Q5) : nœuds de
 * texte et attributs lus par l'utilisateur ou un lecteur d'écran. Les commentaires, blocs
 *
 * @php, scripts, styles, directives et échos {{ }} ne sont pas du texte.
 *
 * Utilisée par tests/Arch/ClientLangTest.php.
 */
final class BladeLiterals
{
    /** Attributs dont la valeur s'affiche ou se lit (HTML et propriétés des composants). */
    public const TEXT_ATTRIBUTES = ['aria-label', 'placeholder', 'title', 'alt', 'label', 'subtitle', 'hint', 'heading', 'text'];

    private const PARENS = '(\((?:[^()\'"]|\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"|(?-1))*\))';

    /**
     * Segments de la vue, dans l'ordre : [type, source]. Types : skip (commentaire, @php,
     * script, style, {!! !!}), directive, echo ({{ }}), tag, text.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function segments(string $source): array
    {
        $patterns = [
            'skip' => '<!DOCTYPE[^>]*>|<!--.*?-->|\{\{--.*?--\}\}|@php\b(?!\s*\().*?@endphp|<script\b.*?</script>|<style\b.*?</style>|\{!!.*?!!\}',
            'echo' => '\{\{.*?\}\}',
            'tag' => '</?(?:[a-zA-Z][\w:.\-]*|\{\{.*?\}\})(?:"[^"]*"|\'[^\']*\'|\{\{.*?\}\}|@\w+\s*'.self::PARENS.'|[^>"\'{@]|[{@])*>',
            'directive' => '@[a-zA-Z]+(?:\s*'.self::PARENS.')?',
        ];

        $regex = '~(?<skip>'.$patterns['skip'].')|(?<echo>'.$patterns['echo'].')|(?<tag>'.$patterns['tag'].')|(?<directive>'.$patterns['directive'].')~s';
        $segments = [];
        $offset = 0;

        preg_match_all($regex, $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

        foreach ($matches as $match) {
            [$text, $position] = $match[0];

            if ($position > $offset) {
                $segments[] = ['text', substr($source, $offset, $position - $offset)];
            }

            foreach (['skip', 'echo', 'tag', 'directive'] as $type) {
                if (($match[$type][0] ?? null) !== null) {
                    $segments[] = [$type, $text];
                    break;
                }
            }

            $offset = $position + strlen($text);
        }

        if ($offset < strlen($source)) {
            $segments[] = ['text', substr($source, $offset)];
        }

        return $segments;
    }

    /**
     * Textes écrits en dur : nœuds de texte contenant une lettre, et attributs de texte
     * non calculés contenant une lettre en dehors d'un écho.
     *
     * @return list<string>
     */
    public static function literals(string $source): array
    {
        $found = [];

        foreach (self::segments($source) as [$type, $chunk]) {
            if ($type === 'text' && preg_match('/\p{L}/u', html_entity_decode($chunk)) === 1) {
                $found[] = trim(preg_replace('/\s+/u', ' ', $chunk) ?? $chunk);
            }

            if ($type === 'tag') {
                foreach (self::textAttributes($chunk) as $value) {
                    $outside = preg_replace('/\{\{.*?\}\}/s', '', $value) ?? $value;

                    if (preg_match('/\p{L}/u', html_entity_decode($outside)) === 1) {
                        $found[] = 'attribut : '.$value;
                    }
                }
            }
        }

        return $found;
    }

    /**
     * Chaînes PHP du code de la vue (échos, directives, blocs @php, attributs liés) qui
     * ressemblent à du texte affiché et ne passent pas par __() : « Mon compte »,
     * « ou similaire ». Les classes CSS, clés et noms de route ne sont pas du texte.
     *
     * @return list<string>
     */
    public static function codeStrings(string $source): array
    {
        $code = '';

        foreach (self::segments($source) as [$type, $chunk]) {
            if (in_array($type, ['echo', 'directive'], true) || ($type === 'skip' && str_starts_with($chunk, '@php'))) {
                $code .= $chunk."\n";
            }

            if ($type === 'tag') {
                preg_match_all('~\s:[\w.:-]+="([^"]*)"|\{\{.*?\}\}|@\w+\s*'.self::PARENS.'~s', $chunk, $matches);
                $code .= implode("\n", array_map(fn (string $m, string $bound): string => $bound !== '' ? $bound : $m, $matches[0], $matches[1]))."\n";
            }
        }

        // Le premier argument de __() et trans_choice() est la clé de traduction.
        $code = preg_replace('~\b(?:__|trans_choice)\(\s*\'(?:[^\'\\\\]|\\\\.)*\'~s', '', $code) ?? $code;
        preg_match_all('~\'((?:[^\'\\\\]|\\\\.)*)\'~s', $code, $matches);

        return array_values(array_filter($matches[1], self::looksLikeText(...)));
    }

    /**
     * Clés littérales passées à __() ou trans_choice() dans une vue ou une classe PHP.
     *
     * @return list<string>
     */
    public static function translationKeys(string $source): array
    {
        preg_match_all('~\b(?:__|trans_choice)\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'~s', $source, $matches);

        return array_values(array_unique(array_map(
            fn (string $key): string => str_replace(["\\'", '\\\\'], ["'", '\\'], $key),
            $matches[1],
        )));
    }

    private static function looksLikeText(string $literal): bool
    {
        $text = stripslashes($literal);

        // Méthodes HTTP et sigles (PUT, DELETE, PDF) : pas des phrases.
        if (preg_match('/\p{L}{2,}/u', $text) !== 1 || preg_match('/^[A-Z]+$/', $text) === 1) {
            return false;
        }

        if (preg_match('/^\p{Lu}/u', $text) === 1 || preg_match('/[À-ÖØ-öø-ÿ]/u', $text) === 1) {
            return true;
        }

        $words = preg_split('/\s+/u', trim($text)) ?: [];

        return count($words) >= 2
            && array_filter($words, fn (string $w): bool => preg_match('/^(?:[\p{L}\']+[,.;:!?]?|[·–—])$/u', $w) !== 1) === [];
    }

    /**
     * @return list<string> valeurs des attributs de texte non liés (sans « : » devant)
     */
    public static function textAttributes(string $tag): array
    {
        $names = implode('|', array_map(fn (string $n): string => preg_quote($n, '~'), self::TEXT_ATTRIBUTES));
        preg_match_all('~(?<=\s)(?:'.$names.')="([^"]*)"~', $tag, $matches);

        return $matches[1];
    }
}
