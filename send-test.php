<?php
declare(strict_types=1);

// Sends a signed sample event to your receiver, the same way YouMonit does.
// Use it to try the receiver on your machine before you expose it.
//
//   php send-test.php http://127.0.0.1:8080/webhook.php            monitor.down
//   php send-test.php http://127.0.0.1:8080/webhook.php up         monitor.up
//
// The secret is read from YOUMONIT_WEBHOOK_SECRET.

require __DIR__ . '/src/Signature.php';

$url    = $argv[1] ?? '';
$which  = $argv[2] ?? 'down';
$secret = getenv('YOUMONIT_WEBHOOK_SECRET') ?: '';
if ($url === '' || $secret === '') {
    fwrite(STDERR, "Usage: YOUMONIT_WEBHOOK_SECRET=... php send-test.php <receiver url> [down|up]\n");
    exit(1);
}

$samples = [
    'down' => ['monitor.down', [
        'monitor_id'          => 123,
        'incident_id'         => 456,
        'http_code'           => 503,
        'error_message'       => 'HTTP 503 Service Unavailable',
        'confirming_checkers' => [],
    ]],
    'up' => ['monitor.up', ['monitor_id' => 123, 'incident_id' => 456]],
];
[$event, $data] = $samples[$which] ?? $samples['down'];

$body = json_encode([
    'event'       => $event,
    'occurred_at' => date(DATE_ATOM),
    'account_id'  => 1,
    'data'        => $data,
], JSON_UNESCAPED_SLASHES);

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 10,
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'X-Ymon-Event: ' . $event,
        'X-Ymon-Delivery: ' . ($argv[3] ?? bin2hex(random_bytes(16))),
        'X-Ymon-Signature: ' . Signature::sign($body, $secret),
        'User-Agent: YouMonit-Webhook/1.0',
    ],
    CURLOPT_POSTFIELDS     => $body,
]);
$response = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

echo "Sent $event\nHTTP $code\n$response\n";
