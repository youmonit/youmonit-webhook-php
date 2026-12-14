<?php
declare(strict_types=1);

/**
 * Receiver for YouMonit webhooks (https://www.youmonit.com).
 *
 * Point a webhook in the app at this file. It
 *   1. accepts POST only,
 *   2. checks the signature against your signing secret,
 *   3. skips a delivery it has already processed,
 *   4. hands the event to src/Handler.php,
 *   5. answers 2xx so YouMonit does not send it again.
 */
require __DIR__ . '/../src/Signature.php';
require __DIR__ . '/../src/Handler.php';

$configFile = __DIR__ . '/../config.php';
$config = (is_file($configFile) ? require $configFile : []) + [
    'secret'      => getenv('YOUMONIT_WEBHOOK_SECRET') ?: '',
    'forward_url' => getenv('FORWARD_URL') ?: '',
    'storage_dir' => __DIR__ . '/../storage',
    'tolerance'   => 300,
];
if (!is_dir($config['storage_dir'])) mkdir($config['storage_dir'], 0700, true);

function respond(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'POST only']);
}
if ($config['secret'] === '') {
    // Refuse to run open: without a secret anybody could post fake outages.
    respond(500, ['error' => 'signing secret is not configured']);
}

// The signature covers the body byte for byte, so read it raw.
$raw = (string) file_get_contents('php://input');

$signature = (string) ($_SERVER['HTTP_X_YMON_SIGNATURE'] ?? '');
if (!Signature::verify($signature, $raw, $config['secret'], (int) $config['tolerance'])) {
    respond(401, ['error' => 'invalid signature']);
}

$payload = json_decode($raw, true);
if (!is_array($payload) || !isset($payload['event'])) {
    respond(400, ['error' => 'invalid payload']);
}

// A delivery that failed on your side is sent again with the same id.
// Remember the ids you have handled, so a retry does not act twice.
$delivery = preg_replace('/[^a-f0-9-]/i', '', (string) ($_SERVER['HTTP_X_YMON_DELIVERY'] ?? ''));
if ($delivery !== '') {
    $seenDir = $config['storage_dir'] . '/seen';
    if (!is_dir($seenDir)) mkdir($seenDir, 0700, true);
    $marker = @fopen($seenDir . '/' . $delivery, 'x');   // fails when the file exists
    if ($marker === false) {
        respond(200, ['ok' => true, 'duplicate' => true]);
    }
    fclose($marker);
}

try {
    (new Handler($config))->handle($payload);
} catch (Throwable $e) {
    // Forget the id and answer 500, so YouMonit tries again later.
    if ($delivery !== '') @unlink($config['storage_dir'] . '/seen/' . $delivery);
    error_log('YouMonit webhook handler failed: ' . $e->getMessage());
    respond(500, ['error' => 'handler failed']);
}

respond(200, ['ok' => true]);
