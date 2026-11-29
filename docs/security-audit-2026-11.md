# Security & quality audit — November 2026

Scope: PHP and npm dependencies, application code, configuration and the full test suite.

## Result

| Check | Before | After |
|---|---|---|
| Known-vulnerable PHP packages | 5 packages, 7 advisories | 0 |
| npm advisories | 0 | 0 |
| Test suite | 406 / 406 pass | 406 / 406 pass |
| Production build (`npm run build`) | passes | passes |

## Fixed

### Dependency updates (patch releases in the same minor line)

| Package | From | To | Advisories closed |
|---|---|---|---|
| symfony/routing | 8.1.11 | 8.1.12 | CVE-2026-133746, CVE-2026-133754 — generated URLs could point to another host |
| symfony/mailer | 8.1.10 | 8.1.12 | CVE-2026-133755, CVE-2026-133751 — STARTTLS reply injection, `require_tls` bypass |
| symfony/http-kernel | 8.1.11 | 8.1.13 | CVE-2026-133743 — forwarded headers changing `asset()` / `absolute_url()` |
| symfony/html-sanitizer | 8.1.11 | 8.1.13 | CVE-2026-133756 — meta-refresh URL check bypass |
| league/csv | 9.29.0 | 9.29.1 | CharsetConverter denial of service |
| symfony/http-foundation | 8.1.11 | 8.1.13 | none — required by the new http-kernel |

### Configuration

- `config/session.php`: session cookies were HTTPS-only only if `SESSION_SECURE_COOKIE` was set, and `.env.example`
  does not set it. They are now HTTPS-only by default when `APP_ENV=production`; the variable still overrides it.

## Reviewed, no change needed

- No raw SQL built from user input; no `{!! !!}` output of user content (the one in the mail template escapes first).
- Preview mode: staff-only, renders drafts inside a transaction that is always rolled back, and the redirect after it
  only accepts a path on this site.
- Booking form: validated against fixed lists, rate limited per device and per email, honeypot and fill-time checks.
- `database/setup/001_create_database_and_users.sql` holds placeholders only, no real passwords.
- No `.env` or other secrets tracked in git.

## After merging

Hostinger deploys from `main`. After the deploy: `composer install --no-dev --optimize-autoloader` and
`php artisan optimize`, then open the home page and the consultation form once to confirm.
