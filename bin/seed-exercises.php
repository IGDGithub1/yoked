<?php

declare(strict_types=1);

/**
 * Make the exercise tables match database/seed/exercises.json. Safe to run again; the deploy
 * runs it after migrations every time.
 *
 *   php bin/seed-exercises.php
 */

use Yoked\Exercises\Seeder;
use Yoked\Exercises\SeedFile;

/** @var Yoked\App $app */
$app = require __DIR__ . '/bootstrap.php';

try {
    $records = SeedFile::load($app->root . '/database/seed/exercises.json');
    $report = (new Seeder($app->db))->seed($records);
} catch (Throwable $e) {
    fwrite(STDERR, "\n" . $e->getMessage() . "\n");
    exit(1);
}

echo 'Exercise library: ' . $report->summary() . "\n";
