# YouMonit webhook receiver in PHP

A small, ready-to-deploy PHP endpoint that receives webhooks from [YouMonit](https://www.youmonit.com) and acts on them. YouMonit watches your websites, APIs, servers and AI agents; a webhook tells your own system the moment a monitor goes down or comes back.

The receiver checks the signature, ignores repeated deliveries, and hands each event to one class you edit. No framework and no dependencies beyond the `curl` extension.

## What is here

| File | What it does |
| --- | --- |
| `public/webhook.php` | The endpoint. Verifies, de-duplicates, answers. |
| `src/Signature.php` | Signature check you can copy into any project. |
| `src/Handler.php` | What happens on each event. **This is the file to change.** |
| `send-test.php` | Sends a signed sample event to your receiver. |
| `config.example.php` | Settings. Copy to `config.php`. |

As shipped, the handler writes each event to `storage/webhook.log` and, if you set `forward_url`, posts a message to a Slack-compatible incoming webhook.

## Try it on your machine

You need PHP 8.1 or newer.

```bash
export YOUMONIT_WEBHOOK_SECRET=any-test-secret
php -S 127.0.0.1:8080 -t public
```

In a second terminal, with the same secret:

```bash
export YOUMONIT_WEBHOOK_SECRET=any-test-secret
php send-test.php http://127.0.0.1:8080/webhook.php down
php send-test.php http://127.0.0.1:8080/webhook.php up
cat storage/webhook.log
```

## Connect it to YouMonit

1. Put the project on a server with HTTPS. Only the `public` folder should be reachable from the web.
2. In [YouMonit](https://www.youmonit.com) open **Settings**, then **Outgoing webhooks** (`https://www.youmonit.com/app/webhooks`).
3. Enter the address of `webhook.php`. It must start with `https://`.
4. Choose the events. With none chosen you get `monitor.down` and `monitor.up`.
5. Create the webhook and copy the **signing secret**. It is shown once.
6. Put the secret in `config.php` (or in the `YOUMONIT_WEBHOOK_SECRET` environment variable).
7. Use the test button next to the webhook. A line `test delivery received` appears in `storage/webhook.log`.

## What YouMonit sends

A `POST` with a JSON body and these headers:

| Header | Content |
| --- | --- |
| `X-Ymon-Event` | Event name, for example `monitor.down` |
| `X-Ymon-Delivery` | Id of the delivery. The same on every retry of it. |
| `X-Ymon-Signature` | `t=<unix time>, v1=<signature>` |
| `User-Agent` | `YouMonit-Webhook/1.0` |

The body always has the same envelope:

```json
{
  "event": "monitor.down",
  "occurred_at": "2026-12-14T10:15:30+00:00",
  "account_id": 42,
  "data": {
    "monitor_id": 123,
    "incident_id": 456,
    "http_code": 503,
    "error_message": "HTTP 503 Service Unavailable",
    "confirming_checkers": []
  }
}
```

| Event | When | `data` |
| --- | --- | --- |
| `monitor.down` | An outage was confirmed and an incident opened. | `monitor_id`, `incident_id`, `http_code`, `error_message`, `confirming_checkers` |
| `monitor.up` | The monitor is back and the incident closed. | `monitor_id`, `incident_id` |

The test button sends `monitor.up` with `"test": true` and `monitor_id` 0 in `data`.

The event carries ids, not names. To get the monitor's name, address or the incident's history, call the API with the id. See the [PHP API examples](https://github.com/youmonit/youmonit-api-php).

## Checking the signature

The signature is an HMAC-SHA256 of the time, a dot and the raw body, keyed with your signing secret:

```php
$expected = hash_hmac('sha256', $t . '.' . $rawBody, $secret);
$valid    = hash_equals($expected, $v1);
```

Three things matter, and `src/Signature.php` does all of them:

- Sign the body **as received**. Decoding and re-encoding the JSON changes the bytes and the check fails.
- Compare with `hash_equals`, not `==`.
- Reject a signature whose time is more than a few minutes old, so a captured request cannot be replayed.

## Retries

YouMonit waits 10 seconds for an answer. Any `2xx` status means delivered. Anything else, or no answer, is tried again after 5 minutes, 30 minutes, 2 hours and 6 hours, five attempts in all.

So:

- Answer fast. Put slow work in a queue.
- Expect the same delivery more than once. The receiver keeps the handled ids in `storage/seen` and answers `200` to a repeat without acting again.
- Answer `2xx` to events you do not handle. The handler does that for you.

## Writing your own handler

Open `src/Handler.php` and change `monitorDown()` and `monitorUp()`:

```php
private function monitorDown(array $payload): void
{
    $d = $payload['data'];
    // Your work: open a ticket, page somebody, flip a feature flag.
    Tickets::open("Monitor {$d['monitor_id']} is down", $d['error_message']);
}
```

If the handler throws, the receiver answers `500` and YouMonit sends the event again later.

## Before you go live

- Serve only `public/`. `config.php` and `storage/` must not be reachable from the web.
- Keep the signing secret out of your repository. `config.php` is in `.gitignore`.
- Clean `storage/seen` now and then, for example files older than a week.

## Links

- [YouMonit](https://www.youmonit.com)
- [API reference](https://www.youmonit.com/docs)
- [PHP API examples](https://github.com/youmonit/youmonit-api-php)
- [Python API examples](https://github.com/youmonit/youmonit-api-python)
- [MCP examples](https://github.com/youmonit/youmonit-mcp-example)
- Questions: support@youmonit.com

## License

MIT
