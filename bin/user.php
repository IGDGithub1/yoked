<?php

declare(strict_types=1);

/**
 * Manage accounts. There is no sign-up screen, so accounts are made here.
 *
 *   php bin/user.php create  --email=you@example.com --name="Your Name"
 *   php bin/user.php password --email=you@example.com
 *   php bin/user.php list
 *   php bin/user.php signout-everywhere --email=you@example.com
 *
 * Passwords are read from the terminal without echo, or from the YOKED_PASSWORD environment
 * variable when there is no terminal. Never pass one as an argument: arguments land in shell
 * history and in the process list.
 */

/** @var Yoked\App $app */
$app = require __DIR__ . '/bootstrap.php';

/**
 * Read `--key=value` and `--key value` options that follow the command. (PHP's getopt() stops
 * at the first bare word, which is the command itself, so it cannot be used here.)
 *
 * @param list<string> $args
 * @return array<string, string>
 */
$parseOptions = static function (array $args): array {
    $options = [];
    for ($i = 0; $i < count($args); $i++) {
        if (!str_starts_with($args[$i], '--')) {
            continue;
        }
        $option = substr($args[$i], 2);
        if (str_contains($option, '=')) {
            [$key, $value] = explode('=', $option, 2);
        } else {
            $key = $option;
            $value = $args[$i + 1] ?? '';
            $i++;
        }
        $options[$key] = trim($value);
    }
    return $options;
};

$command = $argv[1] ?? '';
$opts = $parseOptions(array_slice($argv, 2));
$email = $opts['email'] ?? '';
$name  = $opts['name'] ?? '';

$readPassword = static function (string $prompt): string {
    $env = getenv('YOKED_PASSWORD');
    if (is_string($env) && $env !== '') {
        return $env;
    }
    if (!stream_isatty(STDIN)) {
        fwrite(STDERR, "No terminal to read a password from. Set YOKED_PASSWORD.\n");
        exit(1);
    }
    fwrite(STDOUT, $prompt);
    shell_exec('stty -echo');
    $first = trim((string) fgets(STDIN));
    fwrite(STDOUT, "\nAgain: ");
    $second = trim((string) fgets(STDIN));
    shell_exec('stty echo');
    fwrite(STDOUT, "\n");
    if ($first !== $second) {
        fwrite(STDERR, "The two passwords do not match.\n");
        exit(1);
    }
    return $first;
};

try {
    switch ($command) {
        case 'create':
            if ($email === '' || $name === '') {
                throw new InvalidArgumentException('Usage: create --email=... --name="..."');
            }
            $id = $app->users->create($email, $name, $readPassword('Password: '));
            echo "Created user {$id} for {$email}.\n";
            break;

        case 'password':
            $user = $app->users->findByEmail($email) ?? throw new InvalidArgumentException("No account for {$email}");
            $app->users->setPassword((int) $user['id'], $readPassword('New password: '));
            $app->auth->revokeAll((int) $user['id']);
            echo "Password changed. Remembered devices were signed out.\n";
            break;

        case 'signout-everywhere':
            $user = $app->users->findByEmail($email) ?? throw new InvalidArgumentException("No account for {$email}");
            $app->auth->revokeAll((int) $user['id']);
            echo "Signed out of every remembered device.\n";
            break;

        case 'list':
            foreach ($app->db->all('SELECT id, email, display_name, status, last_seen_at FROM users ORDER BY id') as $u) {
                printf("  %3d  %-32s %-20s %-8s last seen %s\n", $u['id'], $u['email'], $u['display_name'], $u['status'], $u['last_seen_at'] ?? 'never');
            }
            break;

        default:
            fwrite(STDERR, "Commands: create, password, list, signout-everywhere\n");
            exit(1);
    }
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
