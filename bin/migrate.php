<?php

declare(strict_types=1);

/**
 * Apply pending database migrations.
 *
 *   php bin/migrate.php            apply everything pending
 *   php bin/migrate.php --status   list applied and pending, change nothing
 */

/** @var Yoked\App $app */
$app = require __DIR__ . '/bootstrap.php';
$migrator = $app->migrator();

if (in_array('--status', $argv, true)) {
    $applied = $migrator->applied();
    foreach ($migrator->all() as $file) {
        printf("  %s  %s\n", in_array($file, $applied, true) ? 'applied' : 'PENDING', $file);
    }
    exit(0);
}

try {
    $done = $migrator->migrate(static function (string $file): void {
        echo "  applied  {$file}\n";
    });
} catch (Throwable $e) {
    fwrite(STDERR, "\n" . $e->getMessage() . "\n");
    exit(1);
}

echo $done === [] ? "Nothing to migrate.\n" : sprintf("Applied %d migration(s).\n", count($done));
