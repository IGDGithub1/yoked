<?php

declare(strict_types=1);

/**
 * Look at program generation for one person without generating anything.
 *
 *   php bin/program.php --email=someone@example.com --dry-run [--count]
 *   php bin/program.php --email=someone@example.com --check=reply.json
 *
 * --dry-run prints the system prompt, the message and the output schema, made from that
 * person's saved quiz answers. Nothing is sent anywhere unless --count is given: that counts
 * the input tokens with the API's token-counting endpoint (free, but a live call that needs the
 * key in config.php; the owner runs it, never a test).
 *
 * --check reads a program written as JSON (the shape the schema describes) and prints what
 * breaks the rules for that person, the same checks a reply from Claude gets. Use it to try a
 * prompt change offline: hand the dry run to a stand-in coach and check what it writes.
 */

use Yoked\Programs\TooFewExercises;
use Yoked\Quiz\Quiz;

/** @var Yoked\App $app */
$app = require __DIR__ . '/bootstrap.php';

$options = getopt('', ['email:', 'dry-run', 'count', 'check:']);
$email = is_string($options['email'] ?? null) ? $options['email'] : '';
$check = is_string($options['check'] ?? null) ? $options['check'] : null;
if ($email === '' || (!array_key_exists('dry-run', $options) && $check === null)) {
    fwrite(STDERR, "Usage: php bin/program.php --email=someone@example.com --dry-run [--count]\n");
    fwrite(STDERR, "       php bin/program.php --email=someone@example.com --check=reply.json\n");
    fwrite(STDERR, "Programs themselves are made from the app.\n");
    exit(2);
}

$user = $app->users->findByEmail($email);
if ($user === null) {
    fwrite(STDERR, "No account with that email.\n");
    exit(1);
}
$answers = $app->quiz->answers((int) $user['id']);
$missing = Quiz::missing($answers);
if ($missing !== []) {
    fwrite(STDERR, 'The quiz is not finished. Missing: ' . implode(', ', $missing) . "\n");
    exit(1);
}

if ($check !== null) {
    $json = @file_get_contents($check);
    if ($json === false) {
        fwrite(STDERR, "Could not read {$check}.\n");
        exit(1);
    }
    try {
        $errors = $app->generator()->check($answers, $json);
    } catch (TooFewExercises $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    }
    if ($errors === []) {
        echo "Passes every rule.\n";
        exit(0);
    }
    echo count($errors) . " problem(s):\n";
    foreach ($errors as $error) {
        echo "- {$error}\n";
    }
    exit(1);
}

try {
    $request = $app->generator()->request($answers);
} catch (TooFewExercises $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

foreach ($request->system as $i => $block) {
    echo "===== system block " . ($i + 1) . " =====\n{$block}\n\n";
}
foreach ($request->messages as $message) {
    echo "===== {$message['role']} =====\n";
    echo is_string($message['content']) ? $message['content'] : json_encode($message['content'], JSON_PRETTY_PRINT);
    echo "\n\n";
}
echo "===== output schema =====\n" . json_encode($request->schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n\n";
echo "===== request =====\n";
echo "model:      {$app->claude()->model()}\n";
echo "effort:     {$request->effort}\n";
echo "max tokens: {$request->maxTokens}\n";

if (array_key_exists('count', $options)) {
    try {
        echo 'input tokens: ' . $app->claude()->countTokens($request) . "\n";
    } catch (Throwable $e) {
        fwrite(STDERR, 'Could not count tokens: ' . $e->getMessage() . "\n");
        exit(1);
    }
}
