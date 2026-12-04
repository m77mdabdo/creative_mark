# ADR-0009: Separate Filament panel for media buyers

- Status: Proposed (2026-12-04, awaiting owner approval in the pull request)
- Decision: A second Filament panel at /marketing (`MarketingPanelProvider`) for the Media Buyer role, with its own
  permissions (`marketing.*`). `User::canAccessPanel` checks the right of the panel being opened, so media buyers
  never enter /admin and staff roles never enter /marketing; Super Admin enters both. Same guard, session, emailed
  sign-in code and policies as /admin. Campaign sources live in a new polymorphic table (`lead_attributions`)
  instead of new columns on `consultation_requests`, so existing tables are untouched.
- Rejected: a "Marketing" menu group inside /admin (media buyers would share the panel and its navigation with
  content and sales staff); storing tag snippets as raw HTML (script injection risk: only validated IDs are stored).
- Consequences: two Filament panels share the theme and the policy layer; the public site loads advertising tags
  from `window.cmTracking` (resources/js/tracking) after consent.

Details: docs/media-buying/ARCHITECTURE.md.
