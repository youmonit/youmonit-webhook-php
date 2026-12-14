<?php
// Copy to config.php and fill in. config.php is in .gitignore.
// The same values can come from the environment instead:
//   YOUMONIT_WEBHOOK_SECRET, FORWARD_URL
return [
    // Signing secret shown once when you create the webhook in YouMonit.
    'secret' => '',

    // Optional: a Slack-compatible incoming webhook URL to forward alerts to.
    'forward_url' => '',

    // Where the log and the list of handled deliveries are kept.
    // Must be writable by PHP and must not be served by the web server.
    'storage_dir' => __DIR__ . '/storage',

    // Oldest signature accepted, in seconds.
    'tolerance' => 300,
];
