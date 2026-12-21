<?php

declare(strict_types=1);

namespace App\Support\Files;

use Closure;
use OpenSpout\Writer\WriterInterface;

/**
 * Fermeture des tableurs produits par OpenSpout.
 *
 * À la fermeture, OpenSpout supprime son dossier de travail dans le dossier temporaire du
 * système. Sous Windows, un fichier supprimé reste « en cours de suppression » tant qu'un
 * autre programme le tient ouvert (antivirus, indexation) : la suppression du dossier
 * échoue alors quelques millisecondes (« Directory not empty ») et l'export entier tombe.
 *
 * Seul cet échec, sur un dossier situé dans le dossier temporaire du système, est
 * réessayé, brièvement ; s'il persiste, l'erreur d'origine est levée comme avant. Toute
 * autre erreur passe sans changement. Sous Linux (CI, production), la suppression
 * n'échoue pas ainsi et rien ne change.
 */
final class SpreadsheetWriters
{
    public const ATTEMPTS = 20;

    public const PAUSE_MICROSECONDS = 25_000;

    /**
     * @param  (Closure(string, int): void)|null  $pause  attente avant le nouvel essai n° (dossier, essai) ; par défaut 25 ms
     */
    public static function close(WriterInterface $writer, ?Closure $pause = null): void
    {
        self::retryingTempFolderRemoval(static fn () => $writer->close(), $pause);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $operation
     * @param  (Closure(string, int): void)|null  $pause
     * @return T
     */
    public static function retryingTempFolderRemoval(Closure $operation, ?Closure $pause = null): mixed
    {
        $pause ??= static function (string $folder, int $attempt): void {
            usleep(self::PAUSE_MICROSECONDS);
        };

        $previous = null;
        $previous = set_error_handler(static function (int $level, string $message, string $file = '', int $line = 0) use (&$previous, $pause): bool {
            // Erreur masquée par « @ » (dont le nouvel essai ci-dessous) : rien à réessayer ici.
            $folder = (error_reporting() & $level) !== 0 ? self::pendingTempFolder($level, $message) : null;

            if ($folder !== null) {
                for ($attempt = 1; $attempt <= self::ATTEMPTS; $attempt++) {
                    $pause($folder, $attempt);
                    clearstatcache(true, $folder);

                    if (! is_dir($folder) || @rmdir($folder)) {
                        return true;
                    }
                }
            }

            return is_callable($previous) ? (bool) $previous($level, $message, $file, $line) : false;
        });

        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }

    /** Dossier du dossier temporaire du système dont la suppression a échoué, ou null. */
    private static function pendingTempFolder(int $level, string $message): ?string
    {
        if ($level !== E_WARNING || preg_match('/^rmdir\((.+)\): Directory not empty$/', $message, $match) !== 1) {
            return null;
        }

        $temp = self::normalized((string) realpath(sys_get_temp_dir()));
        $folder = self::normalized($match[1]);

        return $temp !== '' && str_starts_with($folder, $temp.'/') && ! str_contains($folder, '/../')
            ? $match[1]
            : null;
    }

    private static function normalized(string $path): string
    {
        $path = rtrim(str_replace('\\', '/', $path), '/');

        return PHP_OS_FAMILY === 'Windows' ? mb_strtolower($path) : $path;
    }
}
