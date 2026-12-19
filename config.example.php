<?php

// Copy to config.php and fill in. On the server, config.php sits in the site folder, one level
// above public_html. It is never committed: this repository is public.
//
// Local development uses the same file at the repository root (it is gitignored).

return [
    // 'production' hides error details from responses. Use 'dev' on the dev site and locally.
    'env' => 'dev',

    'db' => [
        'host' => 'localhost',
        'port' => '3306',
        'name' => 'yoked',
        'user' => 'yoked',
        'pass' => '',
    ],

    'session' => [
        // true on any HTTPS site. false only for local http://127.0.0.1 development.
        'secure' => true,
    ],

    'anthropic' => [
        // Needed for writing programs and for searching foods. A separate key per site keeps dev
        // and production spend apart.
        'api_key' => '',
        'model'   => 'claude-opus-5-5',
    ],

    'food' => [
        // Open Food Facts (barcodes) asks apps to identify themselves: a name, a version and a
        // way to reach you, such as 'Yoked/1.0 (you@example.com)'. Left out, a plain one is sent.
        // 'user_agent' => '',
    ],
];
