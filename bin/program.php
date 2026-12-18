<?php

declare(strict_types=1);

/**
 * Show what a program request would send to Claude, without generating anything.
 *
 *   php bin/program.php --email=someone@example.com --dry-run [--no-count]
 *
 * Prints the system prompt, the message and the size of the output schema, made from that
 * person's saved quiz answers, then counts the input tokens with the token-counting endpoint
 * (free; needs the API key in config.php). --no-count skips the count.
 */

use Yoked\Programs\TooFewExercises;
use Yoked\Quiz\Quiz;

/** @var Yoked\App $app */
$app = require __DIR__ . '/bootstrap.php';

$options = getopt('', ['email:', 'dry-run', 'no-count']);
$email = is_string($options['email'] ?? null) ? $options['email'] : '';
if ($email === '' || !array_key_exists('dry-run', $options)) {
    fwrite(STDERR, "Usage: php bin/program.php --email=someone@example.com --dry-run [--no-count]\n");
    fwrite(STDERR, "Only dry runs: programs are made from the app.\n");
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
$schema = (string) json_encode($request->schema);
echo "===== request =====\n";
echo "model:      {$app->claude()->model()}\n";
echo "effort:     {$request->effort}\n";
echo "max tokens: {$request->maxTokens}\n";
echo 'schema:     ' . strlen($schema) . " bytes\n";

if (!array_key_exists('no-count', $options)) {
    try {
        echo 'input tokens: ' . $app->claude()->countTokens($request) . "\n";
    } catch (Throwable $e) {
        fwrite(STDERR, 'Could not count tokens: ' . $e->getMessage() . "\n");
        exit(1);
    }
}
