# Tasks: kiosk-looks-like-the-dashboard

Spec only. The build is a separate change, after this one merges.

- [ ] 1. Kiosk render (`KioskPlayerView.vue`, the `?kiosk=1` views): render the dashboard page's own header and grid
      (the same components as `/apps/launchpad/{slug}`), without `#header` and without the kiosk band, clock and
      position line (REQ-KIOSK-001, REQ-KIOSK-003). Verify: Vitest on the view; Playwright compares the dashboard page
      and its screen link (same widget order, same bounding boxes relative to the grid, no `#header`, no kiosk bar).
- [ ] 2. Dot indicator (REQ-KIOSKUI-003): keep the dots, drop the text and the countdown; none for one dashboard.
      Verify: `tests/e2e/kiosk-position-indicator.spec.ts` rewritten to count dots.
- [ ] 3. Sign-in state (REQ-KIOSK-009): a widget that needs a login renders its card with its heading and the sign-in
      state on a screen, in the dashboard's language. Verify: Vitest on the widget renderer; Playwright on a screen link
      of a dashboard with a mail widget.
- [ ] 4. Translations for "Meld je aan om dit te zien" (en, nl, every shipped locale); remove the position line strings.
- [ ] 5. Live check against board LpKiosk (pixel pass at 1920 by 1080), then archive and sync the delta into
      `openspec/specs/dashboard-kiosk-mode/spec.md`.
