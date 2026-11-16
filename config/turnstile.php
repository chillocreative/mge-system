<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cloudflare Turnstile
    |--------------------------------------------------------------------------
    |
    | Bot check on the public sign-in / sign-up forms (login, register,
    | forgot-password, and the native-app token endpoints).
    |
    | The site key is public and is handed to the browser. The secret key stays
    | on the server and is only ever sent to Cloudflare's siteverify endpoint.
    |
    | `enabled` left unset means "on whenever a secret key is configured", so an
    | environment that has not been given keys yet (CI, a fresh server) keeps
    | working instead of locking everyone out. Set TURNSTILE_ENABLED=false to
    | switch the check off on purpose, or =true to make a missing key an error
    | (the check then rejects every submission until the keys are set).
    |
    */

    'site_key' => env('TURNSTILE_SITE_KEY'),

    'secret_key' => env('TURNSTILE_SECRET_KEY'),

    'enabled' => env('TURNSTILE_ENABLED'),

    'verify_url' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',

    // Seconds to wait for Cloudflare before giving up (the check then fails closed).
    'timeout' => 5,

];
