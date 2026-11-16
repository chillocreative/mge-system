# Cloudflare Turnstile (bot check on sign-in / sign-up)

Turnstile sits in front of the public auth endpoints. The visitor's browser solves the
widget, sends the token as `cf-turnstile-response`, and the server verifies it with
Cloudflare **before** the controller (so before any credential is looked at).

| Endpoint | Protected |
|---|---|
| `POST /api/login` | yes |
| `POST /api/register` | yes |
| `POST /api/forgot-password` | yes |
| `POST /api/auth/login` (native apps) | yes |
| `POST /api/auth/register` (native apps) | yes |
| `POST /api/reset-password` | no: it needs the token from the reset e-mail |

## Configuration

```
TURNSTILE_SITE_KEY=...      # public; the server puts it in <meta name="turnstile-site-key">
TURNSTILE_SECRET_KEY=...    # private; only ever sent to Cloudflare's siteverify
# TURNSTILE_ENABLED=        # optional, see below
```

- **Secret key never leaves the server and never goes in git.** `.env` is ignored;
  `.env.example` only has placeholders.
- `TURNSTILE_ENABLED` unset = the check is on whenever a secret key is set. So an
  environment without keys (CI, a fresh server) keeps working. `false` turns it off on
  purpose; `true` makes missing keys an error (every submission is refused until set).
- `phpunit.xml` forces it off so the rest of the suite needs no tokens.
- The Cloudflare widget must list the site's hostname (e.g. `app.mge-eng.com`) under
  Turnstile > your widget > Hostname Management, or the widget shows an error.

## Behaviour

- Missing token: `422`, `errors.turnstile`. Bad / expired / reused token: `422`, same key.
- Cloudflare unreachable, timeout, HTTP error, unexpected body, or a wrong secret key: `503`
  and an `error` log line. It **fails closed**; it never lets the request through.
- Tokens are single use. The SPA resets the widget after every failed attempt.
- Code: `app/Services/Turnstile/TurnstileVerifier.php` (the one reusable check),
  `app/Http/Middleware/VerifyTurnstile.php` (alias `turnstile`), `resources/js/components/TurnstileWidget.jsx`.

## Rolling out to production

1. Add the two variables to the server's `.env` (`~/app.mge-eng.com/.env` on cPanel).
2. Confirm `app.mge-eng.com` is listed on the Turnstile widget in the Cloudflare dashboard.
3. Deploy. (Deploying before step 1 is safe: with no keys the check stays off and the
   server logs a warning on each submission in production.)

## Native / mobile clients

`/api/auth/login` and `/api/auth/register` now also need a token, so a native app must
show the Turnstile widget (for example in a WebView) and send `cf-turnstile-response`.
There is no native client in this repository yet. If one ships and a WebView is not
acceptable, replace the check on those two routes with app attestation instead of
removing it.
