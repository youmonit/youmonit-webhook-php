<?php
declare(strict_types=1);

/**
 * Checks that a webhook really comes from YouMonit.
 *
 * Every delivery carries the header
 *
 *     X-Ymon-Signature: t=1765712345, v1=5f2a…
 *
 * where t is the Unix time of the attempt and v1 is
 * HMAC-SHA256("<t>.<raw request body>", <signing secret>) in hex.
 */
final class Signature
{
    /**
     * @param string $header    Value of X-Ymon-Signature.
     * @param string $rawBody   The body exactly as received, before json_decode.
     * @param string $secret    Signing secret shown once when the webhook was created.
     * @param int    $tolerance Oldest accepted signature, in seconds. Stops replays.
     */
    public static function verify(string $header, string $rawBody, string $secret, int $tolerance = 300): bool
    {
        if ($secret === '' || $header === '') return false;

        $parts = [];
        foreach (explode(',', $header) as $piece) {
            [$k, $v] = array_pad(explode('=', trim($piece), 2), 2, '');
            $parts[$k] = $v;
        }
        $t  = $parts['t']  ?? '';
        $v1 = $parts['v1'] ?? '';
        if ($t === '' || $v1 === '' || !ctype_digit($t)) return false;

        if (abs(time() - (int) $t) > $tolerance) return false;

        $expected = hash_hmac('sha256', $t . '.' . $rawBody, $secret);
        return hash_equals($expected, $v1);   // constant-time comparison
    }

    /** Builds the header for a body. Used by the test sender. */
    public static function sign(string $rawBody, string $secret, ?int $time = null): string
    {
        $t = (string) ($time ?? time());
        return 't=' . $t . ', v1=' . hash_hmac('sha256', $t . '.' . $rawBody, $secret);
    }
}
