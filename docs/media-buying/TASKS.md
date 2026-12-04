# Media Buyer Dashboard — Tasks

Each task: ID, priority, goal, files, requirements, acceptance criteria, tests, dependencies.

---

## MB-01 · P0 · Separate marketing panel and Media Buyer role

- **Goal:** Media buyers work in their own dashboard at `/marketing`, isolated from `/admin`.
- **Files:** `app/Enums/Role.php`, `app/Auth/PermissionMatrix.php`, `app/Models/User.php` (`canAccessPanel` per panel), `app/Providers/Filament/MarketingPanelProvider.php`, `bootstrap/providers.php`, `config/marketing.php`, `app/Filament/Marketing/Pages/Dashboard.php`.
- **Requirements:** new role `media_buyer` with `marketing.*` permissions only; panel uses the same email sign-in code (MFA), black-and-gold theme, Arabic/English switch; deny by default.
- **Acceptance:** a media buyer reaches `/marketing` and gets 403 on `/admin`; content/sales roles get 403 on `/marketing`; Super Admin reaches both.
- **Tests:** `tests/Feature/Marketing/MarketingAccessTest.php`; role × permission matrix in `AdminAccessTest` picks up the new role automatically.
- **Dependencies:** none.

## MB-02 · P0 · Tracking settings (pixels without code)

- **Goal:** Paste GTM, GA4, Google Ads (ID + lead label), Meta Pixel, TikTok Pixel and Snap Pixel IDs from the dashboard.
- **Files:** `app/Marketing/TrackingSettings.php`, `app/Filament/Marketing/Pages/EditTracking.php`, `resources/views/app.blade.php`, `app/Http/Middleware/SecurityHeaders.php`.
- **Requirements:** strict regex per ID; values rendered as JSON (`@json`), never as raw HTML; nothing renders on dashboards or in preview; CSP report-only list includes only the vendors' domains; activity log entry on save.
- **Acceptance:** saving a valid ID makes it appear in the public page config on the next load; invalid IDs are rejected with a clear message; clearing an ID removes the tag.
- **Tests:** `tests/Feature/Marketing/TrackingSettingsTest.php` (validation, permission, rendered config, preview mode skip).
- **Dependencies:** MB-01.

## MB-03 · P0 · Campaign attribution on every lead

- **Goal:** Every consultation request and landing-page lead records where it came from.
- **Files:** `app/Marketing/Attribution.php`, `app/Http/Middleware/CaptureAttribution.php`, migration `create_lead_attributions_table`, `app/Models/LeadAttribution.php`, `app/Models/Concerns/HasAttribution.php`, `ConsultationController@store`, consultation infolist (Source section).
- **Requirements:** captures `utm_source|medium|campaign|term|content`, `gclid`, `fbclid`, `ttclid`, `ScCid`, landing path, referrer host; values trimmed, max 150 chars, control characters and tags removed; encrypted first-party cookie, 90 days, last non-direct touch wins; direct visits never overwrite a campaign touch.
- **Acceptance:** visit `/ar?utm_source=snapchat&utm_campaign=riyadh-q1`, book a consultation, the request shows Snapchat / riyadh-q1 in `/admin` and in `/marketing`.
- **Tests:** `tests/Feature/Marketing/AttributionTest.php` (capture, sanitising, last-touch rule, saved on booking, no row without campaign data).
- **Dependencies:** MB-01.

## MB-04 · P0 · Consent banner and conversion events

- **Goal:** Pixels load only after consent; ad platforms receive PageView, Lead and Contact events.
- **Files:** `resources/js/tracking/tracking.ts`, `resources/js/tracking/ConsentBanner.tsx`, `SiteLayout.tsx`, `ConsultationThanks.tsx`, `WhatsAppButton.tsx`, footer contact links, `lang/ui/en.json`, `lang/ui/ar.json`.
- **Requirements:** Google Consent Mode v2 defaults to denied; choice remembered (cookie + localStorage) and can be changed from the footer; `Lead` fires once per reference (`event_id` = reference), never for honeypot submissions (`-0000`); page views on every Inertia navigation; respects reduced motion; RTL.
- **Acceptance:** with no consent, no request goes to any ad vendor; after accepting, the configured pixels load and Meta Pixel Helper / GTM preview show one Lead per booking.
- **Tests:** `npm run typecheck`; feature test that the honeypot thank-you page is marked `test: true`; Playwright spec `tests/e2e/tracking.spec.ts`.
- **Dependencies:** MB-02.

## MB-05 · P1 · Landing pages builder

- **Goal:** The media buyer builds, edits and publishes branded campaign pages without code.
- **Files:** migration `create_landing_pages_tables`, `app/Models/LandingPage.php`, `app/Models/CampaignLead.php`, `app/Filament/Marketing/Resources/LandingPages/*`, `app/Filament/Marketing/Resources/CampaignLeads/*`, `app/Filament/Resources/CampaignLeads/*` (sales follow-up in `/admin`), `app/Http/Controllers/LandingPageController.php`, `app/Http/Requests/LandingLeadRequest.php`, `resources/js/pages/LandingPage.tsx`, `app/Marketing/LeadNotifier.php`, `app/Mail/NewCampaignLead.php`.
- **Requirements:** blocks: hero (image from media library, headline, sub-headline, CTA), benefits, steps, image + text, FAQ, CTA band; form fields selectable (name and phone always required; email, company, country, message optional); thank-you message editable; minimal header (logo + WhatsApp) and footer; `noindex`; draft/published; preview for staff; spam protection identical to booking; team email to notification recipients; views and leads counted per day.
- **Acceptance:** a media buyer creates a page, previews it, publishes it, submits the form on the public URL, sees the lead in `/marketing` with its source, sales see it in `/admin`.
- **Tests:** `tests/Feature/Marketing/LandingPageTest.php` (draft 404, published 200, noindex, submit valid/invalid/HTML/honeypot/throttle, attribution saved, notification sent, stats counted, permission checks).
- **Dependencies:** MB-01, MB-03, MB-04.

## MB-06 · P1 · Reports, UTM builder, export

- **Goal:** One screen that tells the media buyer what is working.
- **Files:** `app/Filament/Marketing/Widgets/*`, `app/Marketing/Reports.php`, `app/Filament/Marketing/Pages/UtmBuilder.php`, export action on campaign leads.
- **Requirements:** leads last 7/30 days, by source, by campaign, per landing page (views, leads, conversion rate); queries indexed and grouped in SQL (no N+1); CSV export without names/phones/emails, with click ids for offline conversion upload.
- **Acceptance:** numbers match the database rows in tests; export opens in Excel with UTF-8 BOM.
- **Tests:** `tests/Feature/Marketing/ReportsTest.php`.
- **Dependencies:** MB-03, MB-05.

## MB-07 · P2 · Meta Conversions API (server side)

- **Goal:** Lead events reach Meta even when the browser pixel is blocked.
- **Files:** `app/Marketing/MetaConversions.php`, `app/Jobs/SendMetaLead.php`, tracking settings (token, test event code).
- **Requirements:** endpoint `https://graph.facebook.com/{version}/{pixel}/events`, version in `config/marketing.php`; SHA-256 hashed normalised email and phone; same `event_id` as the browser event; sent only when the visitor accepted marketing cookies; token encrypted at rest, never rendered back; failures logged without personal data.
- **Acceptance:** with a test event code, the event appears in Events Manager › Test events as deduplicated.
- **Tests:** `tests/Feature/Marketing/MetaConversionsTest.php` (Http::fake payload, hashing, no call without consent or token).
- **Dependencies:** MB-02, MB-05.
