<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/*
 * Restauration (phase 10, lot L7, D102) : scripts/restore-backup.sh. Garde-fous et
 * déroulé avec un faux client de base et un faux artisan (même résultat sur le poste et
 * sur la CI) ; puis la répétition réelle quand les outils MariaDB sont là (poste) : base
 * source remplie, sauvegardée par backup.sh, restaurée dans une base cible différente,
 * puis comparée table par table (nombre de lignes et CHECKSUM TABLE) et fichier par
 * fichier (empreintes). Un test qui ne restaure rien ne prouve rien (D102).
 */

function restoreBash(): ?string
{
    if (PHP_OS_FAMILY !== 'Windows') {
        return 'bash';
    }

    return is_file('C:\\Program Files\\Git\\bin\\bash.exe') ? 'C:\\Program Files\\Git\\bin\\bash.exe' : null;
}

function restorePath(string $path): string
{
    $path = str_replace('\\', '/', $path);

    return PHP_OS_FAMILY === 'Windows' && preg_match('#^([A-Za-z]):/#', $path, $m) === 1 ? '/'.strtolower($m[1]).substr($path, 2) : $path;
}

/**
 * Faux serveur : ~/apps/<env>/shared (.env, storage/app/private), identifiants, faux client
 * de base (journal des appels, deux tables existantes), faux artisan (journal), et un jeu
 * de sauvegarde valide dans backups/set.
 */
function restoreFixture(string $env = 'recette', string $origin = 'recette'): string
{
    $root = storage_path('framework/testing/restore-'.Str::random(8));
    $fs = new Filesystem;
    $fs->ensureDirectoryExists("{$root}/apps/{$env}/shared/storage/app/private/documents");
    file_put_contents("{$root}/apps/{$env}/shared/.env", "DB_DATABASE=aviator_{$env}\n");
    file_put_contents("{$root}/apps/{$env}/shared/storage/app/private/documents/actuel.jpg", 'fichier actuel');
    file_put_contents("{$root}/my.cnf", "[client]\nuser=aviator\n");

    file_put_contents("{$root}/fake-mysql", implode("\n", [
        '#!/usr/bin/env bash',
        'log="$(dirname "$0")/mysql-calls"',
        'printf "%s\n" "$*" >> "$log"',
        'case "$*" in *"SHOW FULL TABLES"*) printf "users\tBASE TABLE\ncontracts\tBASE TABLE\n"; exit 0 ;; esac',
        'if [ ! -t 0 ]; then cat >> "$(dirname "$0")/mysql-stdin"; fi',
        '[ -z "${STUB_IMPORT_FAIL:-}" ] || exit 1',
        '',
    ]));
    file_put_contents("{$root}/fake-artisan", "#!/usr/bin/env bash\nprintf '%s\\n' \"\$*\" >> \"\$(dirname \"\$0\")/artisan-calls\"\n");
    chmod("{$root}/fake-mysql", 0755);
    chmod("{$root}/fake-artisan", 0755);

    $set = "{$root}/backups/set";
    $fs->ensureDirectoryExists("{$set}/stage/private/documents");
    file_put_contents("{$set}/stage/private/documents/sauvegarde.jpg", 'fichier sauvegardé');
    file_put_contents("{$set}/database.sql.gz", gzencode("CREATE TABLE `users` (id int);\n-- Dump completed\n"));
    (new PharData("{$set}/private-files.tar"))->buildFromDirectory("{$set}/stage");
    (new PharData("{$set}/private-files.tar"))->compress(Phar::GZ);
    unlink("{$set}/private-files.tar");
    $fs->deleteDirectory("{$set}/stage");
    file_put_contents("{$set}/SHA256SUMS", hash_file('sha256', "{$set}/database.sql.gz")."  database.sql.gz\n"
        .hash_file('sha256', "{$set}/private-files.tar.gz")."  private-files.tar.gz\n");
    file_put_contents("{$set}/INFO", "environment={$origin}\ndatabase=aviator_{$origin}\n");

    return $root;
}

/**
 * @param  array<string, string>  $env
 */
function runRestore(string $root, string $args, ?string $input = null, array $env = []): Process
{
    $bash = restoreBash();

    if ($bash === null) {
        test()->markTestSkipped('Git Bash introuvable sur ce poste.');
    }

    $process = new Process([$bash, '-c', 'bash scripts/restore-backup.sh '.$args], base_path(), $env + [
        'AVIATOR_PHP' => restorePath(PHP_BINARY),
        'AVIATOR_APPS_DIR' => restorePath($root.'/apps'),
        'AVIATOR_BACKUP_DIR' => restorePath($root.'/backups/safety'),
        'AVIATOR_MY_CNF' => restorePath($root.'/my.cnf'),
        'AVIATOR_MYSQL' => restorePath($root.'/fake-mysql'),
        'AVIATOR_MYSQLDUMP' => restorePath($root.'/fake-mysql'),
        'AVIATOR_ARTISAN' => restorePath($root.'/fake-artisan'),
        'AVIATOR_SKIP_SAFETY_BACKUP' => '1',
        'LC_ALL' => 'C.UTF-8',
    ], $input, 300);
    $process->run();

    return $process;
}

function restoreLog(string $root, string $name): string
{
    return is_file("{$root}/{$name}") ? (string) file_get_contents("{$root}/{$name}") : '';
}

afterEach(function () {
    foreach (glob(storage_path('framework/testing/restore-*')) ?: [] as $dir) {
        (new Filesystem)->deleteDirectory($dir);
    }
});

it('refuse un jeu dont une empreinte ne correspond plus, sans rien toucher', function () {
    $root = restoreFixture();
    file_put_contents("{$root}/backups/set/database.sql.gz", gzencode("DROP TABLE `users`;\n"));

    $process = runRestore($root, 'recette '.escapeshellarg(restorePath("{$root}/backups/set")), "OUI\n");

    expect($process->getExitCode())->toBe(1)
        ->and($process->getErrorOutput())->toContain('Empreinte différente pour database.sql.gz')->toContain('rien n\'a été modifié')
        ->and(restoreLog($root, 'mysql-calls'))->toBe('')
        ->and(restoreLog($root, 'artisan-calls'))->toBe('')
        ->and(is_file("{$root}/apps/recette/shared/storage/app/private/documents/actuel.jpg"))->toBeTrue();
});

it('refuse un jeu incomplet ou un SHA256SUMS qui ne couvre pas les deux fichiers', function () {
    $root = restoreFixture();
    file_put_contents("{$root}/backups/set/SHA256SUMS", explode("\n", (string) file_get_contents("{$root}/backups/set/SHA256SUMS"))[0]."\n");

    expect(runRestore($root, 'recette '.escapeshellarg(restorePath("{$root}/backups/set")), "OUI\n")->getErrorOutput())
        ->toContain('ne couvre pas les deux fichiers');

    unlink("{$root}/backups/set/private-files.tar.gz");
    expect(runRestore($root, 'recette '.escapeshellarg(restorePath("{$root}/backups/set")), "OUI\n")->getErrorOutput())
        ->toContain('Jeu incomplet : private-files.tar.gz absent');

    expect(restoreLog($root, 'mysql-calls'))->toBe('');
});

it('refuse la production sans --confirm-production, puis sans le nom exact de la base', function () {
    $root = restoreFixture('prod', 'prod');
    $set = escapeshellarg(restorePath("{$root}/backups/set"));

    $without = runRestore($root, "prod {$set}", "aviator_prod\n");
    expect($without->getExitCode())->toBe(1)
        ->and($without->getErrorOutput())->toContain('PRODUCTION refusée sans --confirm-production');

    $wrongName = runRestore($root, "prod {$set} --confirm-production", "OUI\n");
    expect($wrongName->getExitCode())->toBe(1)
        ->and($wrongName->getOutput())->toContain('Tapez le nom de la base')
        ->and($wrongName->getErrorOutput())->toContain('Confirmation refusée');

    expect(restoreLog($root, 'mysql-calls'))->not->toContain('DROP')
        ->and(restoreLog($root, 'artisan-calls'))->toBe('');

    $confirmed = runRestore($root, "prod {$set} --confirm-production", "aviator_prod\n");
    expect($confirmed->getExitCode())->toBe(0, $confirmed->getOutput().$confirmed->getErrorOutput());
});

it('avertit sur la recette qu\'un jeu vient de la production et exige OUI', function () {
    $root = restoreFixture('recette', 'prod');
    $set = escapeshellarg(restorePath("{$root}/backups/set"));

    $refused = runRestore($root, "recette {$set}", "oui\n");
    expect($refused->getExitCode())->toBe(1)
        ->and($refused->getOutput())->toContain('ce jeu vient de la PRODUCTION')
        ->and(restoreLog($root, 'artisan-calls'))->toBe('');

    expect(runRestore($root, "recette {$set}", "OUI\n")->getExitCode())->toBe(0);
});

it('restaure dans l\'ordre : maintenance, tables supprimées, import, fichiers, caches, contrôle, remise en ligne', function () {
    $root = restoreFixture();

    $process = runRestore($root, 'recette '.escapeshellarg(restorePath("{$root}/backups/set")), "OUI\n");

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput())
        ->and($process->getOutput())->toContain('Restauration terminée');

    expect(array_values(array_filter(explode("\n", restoreLog($root, 'artisan-calls')))))
        ->toBe(['down --retry=60', 'optimize:clear', 'optimize', 'aviator:check-environment', 'up']);

    $mysql = restoreLog($root, 'mysql-calls');
    expect($mysql)->toContain('SET FOREIGN_KEY_CHECKS = 0; DROP TABLE `users`, `contracts`;')
        ->and($mysql)->toContain('--defaults-extra-file=')
        ->and(restoreLog($root, 'mysql-stdin'))->toContain('CREATE TABLE `users`');

    $private = "{$root}/apps/recette/shared/storage/app";
    expect(is_file("{$private}/private/documents/sauvegarde.jpg"))->toBeTrue()
        ->and(is_file("{$private}/private/documents/actuel.jpg"))->toBeFalse()
        ->and(glob("{$private}/private.avant-restauration-*/documents/actuel.jpg"))->toHaveCount(1)
        ->and(glob("{$private}/.restauration-*"))->toBe([]);
});

it('laisse l\'application en maintenance et le dit si l\'import échoue', function () {
    $root = restoreFixture();

    $process = runRestore($root, 'recette '.escapeshellarg(restorePath("{$root}/backups/set")), "OUI\n", ['STUB_IMPORT_FAIL' => '1']);

    expect($process->getExitCode())->toBe(1)
        ->and($process->getErrorOutput())->toContain('reste en MAINTENANCE')
        ->and(restoreLog($root, 'artisan-calls'))->toBe("down --retry=60\n")
        ->and(is_file("{$root}/apps/recette/shared/storage/app/private/documents/actuel.jpg"))->toBeTrue();
});

it('prend une sauvegarde de sécurité de l\'état actuel avant de restaurer, sans rotation', function () {
    $root = restoreFixture();
    file_put_contents("{$root}/fake-dump", "#!/usr/bin/env bash\necho 'CREATE TABLE `etat_actuel` (id int);'\necho '-- Dump completed'\n");
    chmod("{$root}/fake-dump", 0755);

    $process = runRestore($root, 'recette '.escapeshellarg(restorePath("{$root}/backups/set")), "OUI\n", [
        'AVIATOR_SKIP_SAFETY_BACKUP' => '0',
        'AVIATOR_MYSQLDUMP' => restorePath("{$root}/fake-dump"),
    ]);

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput());
    $safety = glob("{$root}/backups/safety/daily/*/database.sql.gz");
    expect($safety)->toHaveCount(1)
        ->and(gzdecode((string) file_get_contents($safety[0])))->toContain('etat_actuel')
        ->and(is_file("{$root}/backups/set/database.sql.gz"))->toBeTrue();
});

/**
 * Nombre de lignes et CHECKSUM TABLE de chaque table d'une base.
 *
 * @return array<string, array{rows: int, checksum: string}>
 */
function restoreFingerprint(string $connection): array
{
    $db = DB::connection($connection);
    $tables = array_map(fn ($row): string => (string) array_values((array) $row)[0], $db->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"));
    sort($tables);
    $result = [];

    foreach ($tables as $table) {
        $checksum = $db->selectOne("CHECKSUM TABLE `{$table}`");
        $result[$table] = ['rows' => $db->table($table)->count(), 'checksum' => (string) $checksum->Checksum];
    }

    return $result;
}

it('répète une vraie restauration : base et fichiers identiques à la source, table par table (poste)', function () {
    $tools = new Process([restoreBash() ?? 'bash', '-c', 'command -v mariadb && command -v mariadb-dump']);
    $tools->run();

    if (restoreBash() === null || ! $tools->isSuccessful()) {
        $this->markTestSkipped('mariadb et mariadb-dump introuvables (la CI n\'a que le client MySQL) : répétition faite sur le poste.');
    }

    $base = config('database.connections.'.config('database.default'));
    $names = ['restore_src' => 'test_aviator_restore_src', 'restore_dst' => 'test_aviator_restore_dst'];

    foreach ($names as $connection => $database) {
        DB::statement("DROP DATABASE IF EXISTS `{$database}`");
        DB::statement("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        Config::set("database.connections.{$connection}", ['database' => $database] + $base);
    }

    try {
        // Source : schéma complet de l'application et des données, accents et octets compris.
        // Les migrations de réglages (spatie) écrivent par leur propre connexion : la viser aussi.
        Config::set('settings.repositories.database.connection', 'restore_src');
        $this->artisan('migrate', ['--database' => 'restore_src', '--force' => true])->assertSuccessful();
        $src = DB::connection('restore_src');
        expect($src->table('settings')->count())->toBeGreaterThan(0);
        $src->table('agencies')->insert([
            ['code' => 'DJE', 'name' => 'Djerba — siège', 'city' => 'Houmt Souk', 'is_head_office' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'SFX', 'name' => 'Sfax « centre »', 'city' => 'Sfax', 'is_head_office' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $src->table('users')->insert(['name' => 'Amel Trabelsi 🙂', 'email' => 'restauration@aviator.test', 'password' => bcrypt('x'), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $src->statement('CREATE TABLE `octets` (`id` int PRIMARY KEY, `data` varbinary(32)) ENGINE=InnoDB');
        $src->table('octets')->insert(['id' => 1, 'data' => "\x00\xFF\x10binaire"]);

        // Cible : un autre état (une table de plus, des lignes différentes), à remplacer entièrement.
        Config::set('settings.repositories.database.connection', 'restore_dst');
        $this->artisan('migrate', ['--database' => 'restore_dst', '--force' => true])->assertSuccessful();
        Config::set('settings.repositories.database.connection', null);
        DB::connection('restore_dst')->statement('CREATE TABLE `table_en_trop` (id int)');
        DB::connection('restore_dst')->table('agencies')->insert(['code' => 'XXX', 'name' => 'À effacer', 'city' => '—', 'is_head_office' => false, 'is_active' => true]);

        $root = restoreFixture('recette', 'recette');
        file_put_contents("{$root}/my.cnf", "[client]\nuser={$base['username']}\npassword=\"{$base['password']}\"\nhost={$base['host']}\nport={$base['port']}\n");
        $fs = new Filesystem;
        $fs->ensureDirectoryExists("{$root}/apps/prod/shared/storage/app/private/pieces");
        file_put_contents("{$root}/apps/prod/shared/.env", "DB_DATABASE={$names['restore_src']}\n");
        file_put_contents("{$root}/apps/prod/shared/storage/app/private/pieces/cin.jpg", random_bytes(4096));
        file_put_contents("{$root}/apps/recette/shared/.env", "DB_DATABASE={$names['restore_dst']}\n");

        $common = ['AVIATOR_PHP' => restorePath(PHP_BINARY), 'AVIATOR_APPS_DIR' => restorePath("{$root}/apps"), 'AVIATOR_MY_CNF' => restorePath("{$root}/my.cnf"),
            'AVIATOR_MYSQLDUMP' => 'mariadb-dump', 'LC_ALL' => 'C.UTF-8'];
        $backup = new Process([restoreBash(), '-c', 'bash scripts/backup.sh prod'], base_path(), $common + ['AVIATOR_BACKUP_DIR' => restorePath("{$root}/backups/prod")], null, 300);
        $backup->run();
        expect($backup->getExitCode())->toBe(0, $backup->getOutput());

        $set = glob("{$root}/backups/prod/daily/*")[0];
        expect((string) file_get_contents("{$set}/INFO"))->toContain('environment=prod');

        $restore = runRestore($root, 'recette '.escapeshellarg(restorePath($set)), "OUI\n", [
            'AVIATOR_MYSQL' => 'mariadb', 'AVIATOR_MYSQLDUMP' => 'mariadb-dump', 'AVIATOR_SKIP_SAFETY_BACKUP' => '0',
            'AVIATOR_BACKUP_DIR' => restorePath("{$root}/backups/recette"),
        ]);
        expect($restore->getExitCode())->toBe(0, $restore->getOutput().$restore->getErrorOutput())
            ->and($restore->getOutput())->toContain('ce jeu vient de la PRODUCTION');

        DB::purge('restore_dst');
        $source = restoreFingerprint('restore_src');
        $restored = restoreFingerprint('restore_dst');

        expect(array_keys($restored))->toBe(array_keys($source))
            ->and($restored)->toBe($source)
            ->and($restored)->not->toHaveKey('table_en_trop')
            ->and(DB::connection('restore_dst')->table('users')->value('name'))->toBe('Amel Trabelsi 🙂')
            ->and(DB::connection('restore_dst')->table('octets')->value('data'))->toBe("\x00\xFF\x10binaire")
            ->and(hash_file('sha256', "{$root}/apps/recette/shared/storage/app/private/pieces/cin.jpg"))
            ->toBe(hash_file('sha256', "{$root}/apps/prod/shared/storage/app/private/pieces/cin.jpg"))
            ->and(glob("{$root}/backups/recette/daily/*/database.sql.gz"))->toHaveCount(1);
    } finally {
        foreach ($names as $connection => $database) {
            DB::purge($connection);
            DB::statement("DROP DATABASE IF EXISTS `{$database}`");
        }
    }
});
