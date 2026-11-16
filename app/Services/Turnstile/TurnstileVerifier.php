<?php

namespace App\Services\Turnstile;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Server-side check of a Cloudflare Turnstile token.
 *
 * Every protected submission goes through check() before credentials are looked at.
 * Anything other than an explicit "success" from Cloudflare is a refusal, including
 * timeouts and unexpected responses.
 */
class TurnstileVerifier
{
    /** Cloudflare caps tokens at 2048 characters; anything longer is not a real token. */
    private const MAX_TOKEN_LENGTH = 2048;

    /** Whether the check is active. See config/turnstile.php for the rules. */
    public function enabled(): bool
    {
        $flag = config('turnstile.enabled');

        if ($flag === null || $flag === '') {
            return filled(config('turnstile.secret_key'));
        }

        return filter_var($flag, FILTER_VALIDATE_BOOLEAN);
    }

    /** The public site key for the browser, or null when the widget should not be shown. */
    public function siteKeyForClient(): ?string
    {
        if (! $this->enabled()) {
            return null;
        }

        return filled(config('turnstile.site_key')) ? (string) config('turnstile.site_key') : null;
    }

    public function check(?string $token, ?string $ip = null): TurnstileOutcome
    {
        if (blank(config('turnstile.secret_key'))) {
            Log::error('Turnstile is enabled but TURNSTILE_SECRET_KEY is not set; refusing the request.');

            return TurnstileOutcome::Unavailable;
        }

        $token = is_string($token) ? trim($token) : '';

        if ($token === '') {
            return TurnstileOutcome::Missing;
        }

        if (strlen($token) > self::MAX_TOKEN_LENGTH) {
            return TurnstileOutcome::Rejected;
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout((int) config('turnstile.timeout', 5))
                ->post(config('turnstile.verify_url'), array_filter([
                    'secret' => config('turnstile.secret_key'),
                    'response' => $token,
                    'remoteip' => $ip,
                ], fn ($value) => $value !== null && $value !== ''));
        } catch (Throwable $e) {
            Log::error('Turnstile siteverify request failed: '.$e->getMessage());

            return TurnstileOutcome::Unavailable;
        }

        if (! $response->successful()) {
            Log::error('Turnstile siteverify returned HTTP '.$response->status().'.');

            return TurnstileOutcome::Unavailable;
        }

        $body = $response->json();

        if (! is_array($body) || ! array_key_exists('success', $body)) {
            Log::error('Turnstile siteverify returned an unexpected body.');

            return TurnstileOutcome::Unavailable;
        }

        if ($body['success'] === true) {
            return TurnstileOutcome::Passed;
        }

        $codes = (array) ($body['error-codes'] ?? []);

        // These mean the keys or the server are wrong, not that the visitor failed the check.
        if (array_intersect($codes, ['missing-input-secret', 'invalid-input-secret', 'bad-request', 'internal-error'])) {
            Log::error('Turnstile siteverify rejected the request: '.implode(', ', $codes));

            return TurnstileOutcome::Unavailable;
        }

        return TurnstileOutcome::Rejected;
    }
}
