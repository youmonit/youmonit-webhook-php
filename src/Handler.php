<?php
declare(strict_types=1);

/**
 * What to do with each event. This is the file to change.
 *
 * The example writes a line to a log and, when a Slack-compatible incoming
 * webhook URL is configured, posts a message there. Replace the bodies with
 * your own work: open a ticket, switch a load balancer, write to a database.
 *
 * Keep it quick. YouMonit waits 10 seconds for the answer; slow work
 * belongs in a queue that this handler only adds to.
 */
final class Handler
{
    public function __construct(private array $config)
    {
    }

    /** @param array{event:string, occurred_at:string, account_id:int, data:array} $payload */
    public function handle(array $payload): void
    {
        $data = $payload['data'] ?? [];

        // The "Send test" button in the app sends monitor.up with test = true.
        if (!empty($data['test'])) {
            $this->log('test delivery received: ' . ($data['message'] ?? ''));
            return;
        }

        match ($payload['event']) {
            'monitor.down'         => $this->monitorDown($payload),
            'monitor.up'           => $this->monitorUp($payload),
            'monitor.degraded'     => $this->monitorDegraded($payload),
            'monitor.ssl_expiring' => $this->sslExpiring($payload),
            // Every other event (monitor.created, incident.acknowledged,
            // invoice.paid, member.joined, ...) is accepted and noted. Add a
            // branch above for the ones you care about. The README lists
            // them all with their data.
            default                => $this->log($payload['event'] . ' ' . json_encode($data, JSON_UNESCAPED_SLASHES)),
        };
    }

    /**
     * A monitor went down and the outage was confirmed.
     * data: monitor_id, name, type, target, incident_id, http_code, error_message, confirming_checkers
     */
    private function monitorDown(array $payload): void
    {
        $d = $payload['data'];
        $reason = ($d['error_message'] ?? '') ?: ('HTTP ' . ($d['http_code'] ?? '?'));
        $this->log("DOWN {$this->label($d)} incident {$d['incident_id']}: $reason");
        $this->notify(":red_circle: {$this->label($d)} is DOWN: $reason\n" . $this->link($d));
    }

    /**
     * The monitor is back and the incident is closed.
     * data: monitor_id, name, type, target, incident_id
     */
    private function monitorUp(array $payload): void
    {
        $d = $payload['data'];
        $this->log("UP {$this->label($d)} incident " . ($d['incident_id'] ?? '-'));
        $this->notify(":large_green_circle: {$this->label($d)} is back UP\n" . $this->link($d));
    }

    /**
     * The monitor answers, but slowly or with warnings, for longer than you allow.
     * data: monitor_id, name, type, target, incident_id, error_message
     */
    private function monitorDegraded(array $payload): void
    {
        $d = $payload['data'];
        $this->log("DEGRADED {$this->label($d)}: " . ($d['error_message'] ?? ''));
        $this->notify(":large_yellow_circle: {$this->label($d)} is degraded: " . ($d['error_message'] ?? '') . "\n" . $this->link($d));
    }

    /**
     * The HTTPS certificate of a monitored site is about to expire.
     * data: monitor_id, name, target, expires_at, days_left, threshold_days
     */
    private function sslExpiring(array $payload): void
    {
        $d = $payload['data'];
        $this->log("SSL {$this->label($d)} expires {$d['expires_at']} ({$d['days_left']} days left)");
        $this->notify(":lock: The certificate of {$this->label($d)} expires in {$d['days_left']} days\n" . $this->link($d));
    }

    /** "Storefront (https://shop.example.com)", or the id when the name is missing. */
    private function label(array $d): string
    {
        $name = (string) ($d['name'] ?? '');
        if ($name === '') return 'Monitor ' . (int) ($d['monitor_id'] ?? 0);
        return $name . (!empty($d['target']) ? " ({$d['target']})" : '');
    }

    private function link(array $d): string
    {
        return 'https://www.youmonit.com/app/monitors/' . (int) $d['monitor_id'];
    }

    /** Posts {"text": "..."} to a Slack-compatible incoming webhook, when one is set. */
    private function notify(string $text): void
    {
        $url = (string) ($this->config['forward_url'] ?? '');
        if ($url === '') return;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode(['text' => $text]),
        ]);
        curl_exec($ch);
    }

    private function log(string $line): void
    {
        $dir = $this->config['storage_dir'];
        file_put_contents($dir . '/webhook.log', date('c') . ' ' . $line . "\n", FILE_APPEND | LOCK_EX);
    }
}
