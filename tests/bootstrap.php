<?php

declare(strict_types=1);

/**
 * Build a fresh test database from the migrations, once per run.
 *
 * Refuses any database whose name does not end in "_test", so a misconfigured environment
 * variable cannot point the suite at a real database and wipe it.
 */

use Yoked\Tests\Support\TestDatabase;

require dirname(__DIR__) . '/vendor/autoload.php';

date_default_timezone_set('UTC');
TestDatabase::rebuild();
