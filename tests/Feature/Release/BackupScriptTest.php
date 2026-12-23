<?php

use App\Domain\Administration\BackupStatus;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/*
 * Sauvegarde quotidienne (phase 10, lot L6, D101) : scripts/backup.sh, lancé par la tâche
 * cron de cPanel. Le vidage de la base est simulé par un faux mysqldump (même résultat
 * sur le poste et sur la CI) ; un dernier test vide réellement la base de test quand
 * mariadb-dump est disponible (poste Laragon).
 */

function backupBash(): ?string
{
    if (PHP_OS_FAMILY !== 'Windows') {
        return 'bash';
    }

    return is_file('C:\\Program Files\\Git\\bin\\bash.exe') ? 'C:\\Program Files\\Git\\bin\\bash.exe' : null;
}

function backupPath(string $path): string
{
    $path = str_replace('\\', '/', $path);

    return PHP_OS_FAMILY === 'Windows' && preg_match('#^([A-Za-z]):/#', $path, $m) === 1 ? '/'.strtolower($m[1]).substr($path, 2) : $path;
}

/**
 * Faux poste serveur : ~/apps/prod/shared (.env, storage/app/private), dossier des
 * sauvegardes, identifiants et faux outil de vidage.
 */
function backupFixture(): string
{
    $root = storage_path('framework/testing/backup-'.Str::random(8));
    (new Filesystem)->ensureDirectoryExists($root.'/apps/prod/shared/storage/app/private/documents');
    file_put_contents($root.'/apps/prod/shared/.env', "APP_ENV=production\nDB_DATABASE=\"aviator_prod\"\n");
    file_put_contents($root.'/apps/prod/shared/storage/app/private/documents/cin.jpg', 'photo fictive');
    file_put_contents($root.'/my.cnf', "[client]\nuser=aviator\npassword=mot-de-passe-de-test\n");
    file_put_contents($root.'/fake-dump', implode("\n", [
        '#!/usr/bin/env bash',
        'printf "%s\n" "$@" > "$(dirname "$0")/dump-args"',
        'if [ -n "${STUB_FAIL:-}" ]; then echo "Access denied for user aviator (mot-de-passe-de-test)" >&2; exit 2; fi',
        'echo "CREATE TABLE \`users\` (id int);"',
        '[ -n "${STUB_TRUNCATED:-}" ] || echo "-- Dump completed on 2027-01-01  1:30:00"',
        '',
    ]));
    chmod($root.'/fake-dump', 0755);

    return $root;
}

/**
 * @param  array<string, string>  $env
 */
function runBackup(string $root, array $env = [], string $args = 'prod', ?string $dump = null, ?string $binDir = null): Process
{
    $bash = backupBash();

    if ($bash === null) {
        test()->markTestSkipped('Git Bash introuvable sur ce poste.');
    }

    $path = $binDir === null ? '' : 'PATH="'.backupPath($binDir).':$PATH" ';
    $process = new Process([$bash, '-c', $path.'bash scripts/backup.sh '.$args], base_path(), $env + [
        'AVIATOR_PHP' => backupPath(PHP_BINARY),
        'AVIATOR_APPS_DIR' => backupPath($root.'/apps'),
        'AVIATOR_BACKUP_DIR' => backupPath($root.'/backups'),
        'AVIATOR_MY_CNF' => backupPath($root.'/my.cnf'),
        'AVIATOR_MYSQLDUMP' => $dump ?? backupPath($root.'/fake-dump'),
        'LC_ALL' => 'C.UTF-8',
    ], null, 120);
    $process->run();

    return $process;
}

/**
 * @return array<string, mixed>
 */
function backupStatus(string $root): array
{
    return json_decode((string) file_get_contents($root.'/apps/prod/shared/storage/app/backup-status.json'), true, 512, JSON_THROW_ON_ERROR);
}

/**
 * @return list<string>
 */
function backupSets(string $root, string $kind): array
{
    $names = array_map('basename', glob($root.'/backups/'.$kind.'/*', GLOB_ONLYDIR) ?: []);
    sort($names);

    return $names;
}

afterEach(function () {
    foreach (glob(storage_path('framework/testing/backup-*')) ?: [] as $dir) {
        (new Filesystem)->deleteDirectory($dir);
    }
});

it('sauvegarde la base et les fichiers privés, avec empreintes, copie mensuelle et fichier d\'état', function () {
    $root = backupFixture();

    $process = runBackup($root, ['AVIATOR_BACKUP_STAMP' => '20270115_013000']);

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput());

    $set = $root.'/backups/daily/20270115_013000';
    expect(gzdecode((string) file_get_contents($set.'/database.sql.gz')))->toContain('CREATE TABLE `users`')
        ->and(backupSets($root, 'monthly'))->toBe(['2027-01'])
        ->and(is_file($root.'/backups/last-error.log'))->toBeFalse()
        ->and((string) file_get_contents($set.'/INFO'))->toBe("environment=prod\ndatabase=aviator_prod\ncreated=20270115_013000\n")
        ->and(is_file($root.'/backups/monthly/2027-01/INFO'))->toBeTrue();

    $args = (string) file_get_contents($root.'/dump-args');
    expect($args)->toContain('--single-transaction')->toContain('--defaults-extra-file=')->toContain('aviator_prod')
        ->not->toContain('mot-de-passe-de-test');

    $sums = [];
    foreach (file($set.'/SHA256SUMS', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        [$hash, $file] = preg_split('/\s+/', $line, 2);
        $sums[$file] = $hash;
    }
    expect($sums)->toBe([
        'database.sql.gz' => hash_file('sha256', $set.'/database.sql.gz'),
        'private-files.tar.gz' => hash_file('sha256', $set.'/private-files.tar.gz'),
    ]);

    $phar = new PharData($set.'/private-files.tar.gz');
    expect(isset($phar['private/documents/cin.jpg']))->toBeTrue();

    $status = backupStatus($root);
    expect($status['environment'])->toBe('prod')
        ->and($status['last_run']['result'])->toBe('success')
        ->and($status['last_success']['set'])->toBe('20270115_013000')
        ->and(array_column($status['last_success']['files'], 'sha256', 'name'))->toBe($sums)
        ->and(array_column($status['daily'], 'name'))->toBe(['20270115_013000'])
        ->and(array_column($status['monthly'], 'name'))->toBe(['2027-01'])
        ->and($status['retention'])->toBe(['daily' => 14, 'monthly' => 6]);
});

/**
 * Faux « mv », placé en tête du PATH : refuse les STUB_MV_FAILS premiers renommages du
 * dossier de travail comme le fait Windows quand l'antivirus tient un fichier ouvert,
 * puis passe la main au vrai mv.
 */
function lockingMv(string $root): string
{
    $bin = $root.'/bin';
    mkdir($bin);
    file_put_contents($bin.'/mv', implode("\n", [
        '#!/usr/bin/env bash',
        'case "$1" in',
        '  */.en-cours-*)',
        '    count="$(dirname "$0")/mv-count"; n=$(( $(cat "$count" 2> /dev/null || echo 0) + 1 )); echo "$n" > "$count"',
        '    if [ "$n" -le "$STUB_MV_FAILS" ]; then echo "mv: cannot move \'$1\' to \'$2\': Permission denied" >&2; exit 1; fi ;;',
        'esac',
        'PATH="${PATH#*:}" exec mv "$@"',
        '',
    ]));
    chmod($bin.'/mv', 0755);

    return $bin;
}

it('réessaie de placer le jeu tant que le dossier de travail est brièvement bloqué (antivirus sous Windows)', function () {
    $root = backupFixture();

    $process = runBackup($root, ['AVIATOR_BACKUP_STAMP' => '20270115_013000', 'STUB_MV_FAILS' => '2'], binDir: lockingMv($root));

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput())
        ->and($process->getOutput())->toContain('Dossier de travail encore occupé')
        ->and((int) file_get_contents($root.'/bin/mv-count'))->toBe(3)
        ->and(backupSets($root, 'daily'))->toBe(['20270115_013000'])
        ->and(glob($root.'/backups/daily/.en-cours-*'))->toBe([])
        ->and(is_file($root.'/backups/last-error.log'))->toBeFalse()
        ->and(backupStatus($root)['last_success']['set'])->toBe('20270115_013000');

    $set = $root.'/backups/daily/20270115_013000';
    expect(explode('  ', file($set.'/SHA256SUMS')[0])[0])->toBe(hash_file('sha256', $set.'/database.sql.gz'));
});

it('échoue sans jeu partiel si le dossier de travail reste bloqué', function () {
    $root = backupFixture();

    $process = runBackup($root, ['AVIATOR_BACKUP_STAMP' => '20270115_013000', 'STUB_MV_FAILS' => '99'], binDir: lockingMv($root));

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())->toContain('Impossible de placer le jeu 20270115_013000')
        ->and((int) file_get_contents($root.'/bin/mv-count'))->toBe(10)
        ->and(backupSets($root, 'daily'))->toBe([])
        ->and(glob($root.'/backups/daily/.en-cours-*'))->toBe([])
        ->and(is_dir($root.'/backups/.lock'))->toBeFalse()
        ->and((string) file_get_contents($root.'/backups/last-error.log'))->toContain('Permission denied')
        ->and(backupStatus($root)['last_run']['result'])->toBe('failed')
        ->and(backupStatus($root)['last_success'])->toBeNull();
});

it('garde les N derniers jeux quotidiens et mensuels ; la copie mensuelle survit à la rotation', function () {
    $root = backupFixture();
    $env = ['AVIATOR_KEEP_DAILY' => '2', 'AVIATOR_KEEP_MONTHLY' => '2'];

    foreach (['20270130_013000', '20270131_013000', '20270201_013000', '20270202_013000', '20270301_013000'] as $stamp) {
        expect(runBackup($root, $env + ['AVIATOR_BACKUP_STAMP' => $stamp])->getExitCode())->toBe(0);
    }

    expect(backupSets($root, 'daily'))->toBe(['20270202_013000', '20270301_013000'])
        ->and(backupSets($root, 'monthly'))->toBe(['2027-02', '2027-03'])
        ->and(hash_file('sha256', $root.'/backups/monthly/2027-02/database.sql.gz'))
        ->toBe(explode('  ', file($root.'/backups/monthly/2027-02/SHA256SUMS')[0])[0])
        ->and(array_column(backupStatus($root)['daily'], 'name'))->toBe(['20270301_013000', '20270202_013000']);
});

it('échoue sans jeu partiel, garde la dernière réussite et ne met aucun détail sensible dans l\'état', function () {
    $root = backupFixture();
    runBackup($root, ['AVIATOR_BACKUP_STAMP' => '20270115_013000']);

    $process = runBackup($root, ['AVIATOR_BACKUP_STAMP' => '20270116_013000', 'STUB_FAIL' => '1']);

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())->toContain('Vidage de la base impossible')
        ->and(backupSets($root, 'daily'))->toBe(['20270115_013000'])
        ->and(glob($root.'/backups/daily/.en-cours-*'))->toBe([])
        ->and(is_dir($root.'/backups/.lock'))->toBeFalse()
        ->and((string) file_get_contents($root.'/backups/last-error.log'))->toContain('Access denied');

    $raw = (string) file_get_contents($root.'/apps/prod/shared/storage/app/backup-status.json');
    $status = backupStatus($root);
    expect($status['last_run']['result'])->toBe('failed')
        ->and($status['last_run']['message'])->toBe('Vidage de la base impossible.')
        ->and($status['last_success']['set'])->toBe('20270115_013000')
        ->and($raw)->not->toContain('Access denied')->not->toContain('mot-de-passe-de-test');
});

it('refuse un vidage tronqué (fin de fichier absente)', function () {
    $root = backupFixture();

    $process = runBackup($root, ['AVIATOR_BACKUP_STAMP' => '20270115_013000', 'STUB_TRUNCATED' => '1']);

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())->toContain('Vidage de la base incomplet')
        ->and(backupSets($root, 'daily'))->toBe([])
        ->and(backupStatus($root)['last_success'])->toBeNull();
});

it('refuse sans identifiants, sans environnement valide, et reprend après un verrou abandonné', function () {
    $root = backupFixture();

    expect(runBackup($root, args: '')->getExitCode())->toBe(1)
        ->and(runBackup($root, args: 'production')->getExitCode())->toBe(1);

    unlink($root.'/my.cnf');
    $missing = runBackup($root, ['AVIATOR_BACKUP_STAMP' => '20270115_013000']);
    expect($missing->getExitCode())->toBe(1)
        ->and(backupStatus($root)['last_run']['message'])->toBe('Identifiants de la base introuvables (my.cnf).');

    file_put_contents($root.'/my.cnf', "[client]\nuser=aviator\n");
    mkdir($root.'/backups/.lock');
    file_put_contents($root.'/backups/.lock/pid', '999999');
    $resumed = runBackup($root, ['AVIATOR_BACKUP_STAMP' => '20270115_013100']);

    expect($resumed->getExitCode())->toBe(0, $resumed->getOutput())
        ->and($resumed->getOutput())->toContain('Verrou d\'une sauvegarde interrompue retiré');
});

it('vide réellement la base de test avec mariadb-dump (poste)', function () {
    $which = new Process([backupBash() ?? 'bash', '-c', 'command -v mariadb-dump']);
    $which->run();

    if (backupBash() === null || ! $which->isSuccessful()) {
        $this->markTestSkipped('mariadb-dump introuvable (la CI n\'a que le client MySQL) : essai réel fait sur le poste.');
    }

    $root = backupFixture();
    $db = config('database.connections.'.config('database.default'));
    file_put_contents($root.'/apps/prod/shared/.env', 'DB_DATABASE='.$db['database']."\n");
    file_put_contents($root.'/my.cnf', "[client]\nuser={$db['username']}\npassword=\"{$db['password']}\"\nhost={$db['host']}\nport={$db['port']}\n");

    $process = runBackup($root, ['AVIATOR_BACKUP_STAMP' => '20270115_013000'], dump: 'mariadb-dump');
    unlink($root.'/my.cnf');

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput());

    $sql = (string) gzdecode((string) file_get_contents($root.'/backups/daily/20270115_013000/database.sql.gz'));
    expect($sql)->toContain('CREATE TABLE `users`')->toContain('CREATE TABLE `migration_runs`')->toContain('-- Dump completed');
});

it('écrit un fichier d\'état que l\'application lit tel quel', function () {
    $root = backupFixture();
    runBackup($root, ['AVIATOR_BACKUP_STAMP' => '20270115_013000']);
    runBackup($root, ['AVIATOR_BACKUP_STAMP' => '20270116_013000', 'STUB_FAIL' => '1']);
    config(['aviator.backup.status_file' => $root.'/apps/prod/shared/storage/app/backup-status.json']);

    $status = BackupStatus::read();

    expect($status->missing())->toBeFalse()
        ->and($status->unreadable())->toBeFalse()
        ->and($status->lastRunFailed())->toBeTrue()
        ->and($status->lastRunMessage())->toBe('Vidage de la base impossible.')
        ->and($status->lastSuccessAt())->not->toBeNull()
        ->and($status->stale())->toBeFalse()
        ->and($status->lastSuccessBytes())->toBeGreaterThan(0)
        ->and(array_column($status->sets('daily'), 'name'))->toBe(['20270115_013000'])
        ->and($status->retention('daily'))->toBe(14);
});
