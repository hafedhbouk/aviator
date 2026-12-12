<?php

declare(strict_types=1);

namespace App\Domain\Administration;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * État des sauvegardes (phase 10, lot L6, D101, J-08), lu dans le fichier écrit par
 * scripts/backup.sh (`aviator.backup.status_file`). L'application ne lance aucune
 * sauvegarde (exec et proc_open désactivés, D14) : elle lit, affiche et alerte.
 *
 * Le fichier ne contient ni identifiant ni message d'erreur brut (le détail d'un échec
 * reste dans ~/backups/<env>/last-error.log, sur le serveur).
 */
final class BackupStatus
{
    /**
     * @param  array<string, mixed>|null  $data
     */
    private function __construct(private readonly ?array $data, private readonly bool $unreadable) {}

    public static function read(): self
    {
        $path = (string) config('aviator.backup.status_file');

        if (! is_file($path)) {
            return new self(null, false);
        }

        try {
            $data = json_decode((string) file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return new self(null, true);
        }

        return is_array($data) && ($data['version'] ?? null) === 1 ? new self($data, false) : new self(null, true);
    }

    /** Aucun fichier d'état : la tâche cron n'a encore jamais tourné. */
    public function missing(): bool
    {
        return $this->data === null && ! $this->unreadable;
    }

    /** Fichier présent mais illisible ou d'un format inconnu. */
    public function unreadable(): bool
    {
        return $this->unreadable;
    }

    public function lastSuccessAt(): ?CarbonImmutable
    {
        return self::time($this->data['last_success']['finished_at'] ?? null);
    }

    public function lastRunAt(): ?CarbonImmutable
    {
        return self::time($this->data['last_run']['finished_at'] ?? null);
    }

    public function lastRunFailed(): bool
    {
        return ($this->data['last_run']['result'] ?? null) === 'failed';
    }

    /** Message court du dernier passage (sans donnée sensible, écrit par le script). */
    public function lastRunMessage(): string
    {
        return (string) ($this->data['last_run']['message'] ?? '');
    }

    /** Taille du dernier jeu réussi (base et fichiers), en octets. */
    public function lastSuccessBytes(): int
    {
        $bytes = 0;

        foreach ((array) ($this->data['last_success']['files'] ?? []) as $file) {
            $bytes += is_array($file) ? (int) ($file['bytes'] ?? 0) : 0;
        }

        return $bytes;
    }

    /** Aucune sauvegarde réussie depuis plus de `aviator.backup.stale_hours` heures (ou jamais). */
    public function stale(?CarbonImmutable $now = null): bool
    {
        $at = $this->lastSuccessAt();

        return $at === null || $at->lt(($now ?? CarbonImmutable::now())->subHours((int) config('aviator.backup.stale_hours', 26)));
    }

    /**
     * Jeux conservés sur le serveur, du plus récent au plus ancien.
     *
     * @return list<array{name: string, bytes: int}>
     */
    public function sets(string $kind): array
    {
        $sets = [];

        foreach ((array) ($this->data[$kind] ?? []) as $set) {
            if (is_array($set) && is_string($set['name'] ?? null)) {
                $sets[] = ['name' => $set['name'], 'bytes' => (int) ($set['bytes'] ?? 0)];
            }
        }

        return $sets;
    }

    public function retention(string $kind): int
    {
        return (int) ($this->data['retention'][$kind] ?? 0);
    }

    /**
     * Date d'un jeu quotidien d'après son nom (AAAAMMJJ_HHMMSS, heure du serveur).
     */
    public static function setDate(string $name): ?CarbonImmutable
    {
        if (preg_match('/^\d{8}_\d{6}$/', $name) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromFormat('Ymd_His', $name, (string) config('app.timezone')) ?: null;
    }

    /** Taille lisible, en Mo (au moins 0,1 Mo). */
    public static function megabytes(int $bytes): string
    {
        return number_format(max(0.1, $bytes / StorageUsage::BYTES_PER_MB), 1, ',', "\u{202F}").' Mo';
    }

    private static function time(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->setTimezone((string) config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }
}
