<?php

declare(strict_types=1);

/**
 * Prepares the offline tests in app/e2e/: a fresh database, people each with a program started
 * this week, and a config file for the local server at the path given.
 *
 *   php tests/e2e/setup.php /tmp/yoked-e2e-config.php
 *
 * The database is YOKED_TEST_DB_NAME, or yoked_e2e_test. As for PHPUnit, the name must end in
 * _test, and the database is dropped and built again. Claude is never called: FakeClaude
 * writes the program.
 */

use Yoked\App;
use Yoked\Clock;
use Yoked\Config;
use Yoked\Db\Db;
use Yoked\Tests\Support\FakeClaude;
use Yoked\Tests\Support\ProgramFixtures as F;
use Yoked\Tests\Support\TestClient;
use Yoked\Tests\Support\TestDatabase;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

date_default_timezone_set('UTC');

$configFile = $argv[1] ?? '';
if ($configFile === '') {
    fwrite(STDERR, "usage: php tests/e2e/setup.php <config file to write>\n");
    exit(1);
}

// The same defaults as phpunit.xml.dist, with a database of its own.
$defaults = [
    'YOKED_TEST_DB_HOST' => '127.0.0.1',
    'YOKED_TEST_DB_PORT' => '3306',
    'YOKED_TEST_DB_NAME' => 'yoked_e2e_test',
    'YOKED_TEST_DB_USER' => 'yoked',
    'YOKED_TEST_DB_PASS' => 'yoked',
];
foreach ($defaults as $name => $value) {
    if (!is_string(getenv($name)) || getenv($name) === '') {
        putenv("{$name}={$value}");
    }
}
TestDatabase::rebuild();

$values = [
    'env'     => 'test',
    'db'      => [
        'host' => getenv('YOKED_TEST_DB_HOST'),
        'port' => getenv('YOKED_TEST_DB_PORT'),
        'name' => getenv('YOKED_TEST_DB_NAME'),
        'user' => getenv('YOKED_TEST_DB_USER'),
        'pass' => getenv('YOKED_TEST_DB_PASS'),
    ],
    // The tests run over plain http on 127.0.0.1.
    'session' => ['secure' => false],
    'storage' => sys_get_temp_dir() . '/yoked-e2e-storage',
];
file_put_contents($configFile, "<?php\n\nreturn " . var_export($values, true) . ";\n");

$config = new Config($values);
$claude = new FakeClaude();
$app = new App($config, Db::fromConfig($config), TestDatabase::root(), new Clock(), $claude);

// One person per test, so the tests do not share workouts. The password is the tests' own.
$people = ['offline@example.com' => 'Olive', 'tabs@example.com' => 'Tab', 'expired@example.com' => 'Ezra', 'other@example.com' => 'Otto'];
foreach ($people as $email => $name) {
    $app->users->create($email, $name, 'offline test passphrase');
    $browser = new TestClient($app);
    $browser->signIn($email, 'offline test passphrase');
    $browser->put('quiz', ['answers' => F::answers()]);
    $claude->queue(FakeClaude::json(F::program()));
    $made = $browser->post('programs')->data();
    $id = is_array($made) && is_array($made['program'] ?? null) ? $made['program']['id'] : null;
    $started = $browser->post("programs/{$id}/start", ['week' => 'this']);
    if ($started->status !== 200) {
        fwrite(STDERR, "setup: could not start a program for {$email}: {$started->body}\n");
        exit(1);
    }
}

echo "setup: {$configFile}\n";
