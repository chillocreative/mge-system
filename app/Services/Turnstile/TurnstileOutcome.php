<?php

namespace App\Services\Turnstile;

enum TurnstileOutcome
{
    /** Cloudflare confirmed the token. */
    case Passed;

    /** No token was sent (the widget did not finish, or the client skipped it). */
    case Missing;

    /** A token was sent but Cloudflare refused it (invalid, expired or already used). */
    case Rejected;

    /** The check could not be completed (network error, timeout, bad response, missing keys). Fails closed. */
    case Unavailable;
}
