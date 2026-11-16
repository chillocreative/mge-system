<?php

namespace App\Http\Middleware;

use App\Services\Turnstile\TurnstileOutcome;
use App\Services\Turnstile\TurnstileVerifier;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects a submission unless it carries a valid Cloudflare Turnstile token
 * (`cf-turnstile-response`). Runs before the controller, so credentials are never
 * checked for a request that did not pass the bot check.
 */
class VerifyTurnstile
{
    public function __construct(private TurnstileVerifier $verifier) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->verifier->enabled()) {
            if (app()->isProduction()) {
                Log::warning('Turnstile is not configured; a public auth form was submitted without a bot check.');
            }

            return $next($request);
        }

        $outcome = $this->verifier->check($request->input('cf-turnstile-response'), $request->ip());

        return match ($outcome) {
            TurnstileOutcome::Passed => $next($request),
            TurnstileOutcome::Missing => $this->refuse('Please complete the security check and try again.', 422),
            TurnstileOutcome::Rejected => $this->refuse('The security check failed or expired. Please try again.', 422),
            TurnstileOutcome::Unavailable => $this->refuse('We could not verify the security check right now. Please try again in a moment.', 503),
        };
    }

    private function refuse(string $message, int $status): Response
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => ['turnstile' => [$message]],
        ], $status);
    }
}
