# Tasks: kiosk-looks-like-the-dashboard

Spec only. The build is a separate change, after this one merges.

- [x] 1. Kiosk render (`KioskPlayerView.vue`, the `?kiosk=1` views): render the dashboard page's own header and grid
      (the same components as `/apps/launchpad/{slug}`), without `#header` and without the kiosk band, clock and
      position line (REQ-KIOSK-001, REQ-KIOSK-003). Verify: Vitest on the view; Playwright compares the dashboard page
      and its screen link (same widget order, same bounding boxes relative to the grid, no `#header`, no kiosk bar).
- [x] 2. Dot indicator (REQ-KIOSKUI-003): keep the dots, drop the text and the countdown; none for one dashboard.
      Verify: `tests/e2e/kiosk-position-indicator.spec.ts` rewritten to count dots.
- [x] 3. Sign-in state (REQ-KIOSK-009): a widget that needs a login renders its card with its heading and the sign-in
      state on a screen, in the dashboard's language. Verify: Vitest on the widget renderer; Playwright on a screen link
      of a dashboard with a mail widget.
- [x] 4. Translations for "Meld je aan om dit te zien" (en, nl, every shipped locale); remove the position line strings.
      Built: KioskPlayerView renders DashboardPageHeader and PublicDashboardGrid in `screen` mode (the dashboard page's
      60 px rows and 16 px gutters), no band, clock or position text; sign-in state in PublicDashboardGrid; strings in
      every shipped locale. Vitest green; `tests/e2e/kiosk-looks-like-the-dashboard.spec.ts` and the rewritten
      `kiosk-position-indicator.spec.ts` are written and run live under task 5.
- [x] 5. Live check against board LpKiosk (pixel pass at 1920 by 1080), then archive and sync the delta into
      `openspec/specs/dashboard-kiosk-mode/spec.md`.

Live check (help-launchpad-3, 29 Nov 2026, NC 34 sandbox, 1920 by 1080): the screen link and `/apps/launchpad/{slug}`
measured side by side; every widget's box relative to the grid equal within 1 px once the screen took the page's
28 px inset (#2572). e2e dashboard-kiosk-mode, kiosk-position-indicator, kiosk-looks-like-the-dashboard and
dashboard-show-on-a-screen 34/34 green live. Delta synced into `openspec/specs/dashboard-kiosk-mode/spec.md`
(REQ- count 24 to 34, none lost).
