---
kind: spec
depends_on: []
chain: []
---

# Proposal: kiosk-looks-like-the-dashboard

## Why

Ruben's review of 29 November 2026, launchpad item 40. The screen view of a dashboard (the public screen link
`/apps/launchpad/kiosk/{token}`, played by `KioskPlayerView.vue`) draws its own page today: a band in the house colour
with the emblem, the dashboard's name and a clock, a grid of its own (`PublicDashboardGrid`) and, bottom right, the
position line "2 van 4 · volgende over 18 s" (REQ-KIOSKUI-003). The dashboard page (`/apps/launchpad/{slug}`, boards
`launchpad/LpVandaag` and `launchpad/LpWerkplek`) looks different: its own header row with title and greeting, the
twelve-column grid on the page ground, the widget cards.

Ruben's decision: the screen view looks exactly like the dashboard page, with two differences only. There is no
Nextcloud top bar, and nothing replaces it: no kiosk bar with a clock or a playlist position. A clock on a screen is the
Clock widget the owner adds to the dashboard. The one content difference is that a widget that needs a login shows a
calm "Meld je aan om dit te zien" state. A playlist rotates without a bar; at most a subtle dot indicator in a corner.

Board `launchpad/LpKiosk` is redrawn accordingly (design-system PR 1226): the top part of LpVandaag at 1920 by 1080,
without the Nextcloud top bar, with Ongelezen mail and Mijn zaken in their sign-in state and four small dots bottom
right. The board note reads: "Schermweergave: gelijk aan het dashboard, zonder bovenbalk en zonder eigen balk; een klok
is een widget." Boards are canon, so the spec follows the board.

## What changes

All in `dashboard-kiosk-mode`:

- **REQ-KIOSK-001 (modified)**: a chrome-less render is the dashboard page itself, with the same layout, widgets,
  spacing and theme, minus the Nextcloud top bar and without any replacement bar. The dashboard's own page header
  (title, greeting, date) stays, because it is part of the dashboard; the actions a signed-in person has there (Meer,
  Download) are not drawn on a screen.
- **REQ-KIOSK-003 (modified)**: a playlist rotates without a visible bar. Each entry renders as in REQ-KIOSK-001.
- **REQ-KIOSKUI-003 (modified, reduced)**: the screen no longer says where the playlist is in words. The position line
  and the countdown go. What remains is an optional, subtle dot indicator in the bottom right corner: one dot per
  entry, the current one darker, no text, no countdown, not a control, hidden from screen readers except for the polite
  announcement when the dashboard changes. A playlist of one dashboard shows no dots.
- **REQ-KIOSK-009 (added)**: a widget that needs a login shows, on a screen, the sign-in state under its own heading,
  in the same card and at the same place as on the dashboard page.

## Reason and migration for REQ-KIOSKUI-003

**Reason**: Ruben, 29 Nov 2026, item 40: the kiosk bar goes and no bar replaces it; the screen is the dashboard. A line
of text with a countdown is a bar in miniature. Board LpKiosk now draws four dots and nothing else.

**Migration**: `KioskPlayerView.vue` drops `positionText`, the countdown timer behind it and the
`kiosk-position` text; the dots (`kiosk-player__dots`) stay as the indicator and keep `aria-hidden`. The polite
announcement on a dashboard change (`kiosk-announcement`) stays. `tests/e2e/kiosk-position-indicator.spec.ts` changes
from reading "1 van 2" to counting dots and checking which one is current; the one-dashboard case keeps asserting that
nothing is shown. The translations of the position line can go.

## Out of scope

- The playlist API (REQ-KIOSK-002), the refresh and resilience rules (REQ-KIOSK-004, REQ-KIOSK-005), screen links
  (REQ-KIOSK-006 to REQ-KIOSK-008) and the admin Kiosk tab (REQ-KIOSKUI-001): unchanged.
- A Clock widget. If none exists in the widget registry, that is its own change.
- Which widgets need a login is each widget's own rule (widgets spec); this change says only how such a widget looks
  on a screen.

## Boards

LpKiosk (redrawn), LpVandaag, LpWerkplek (the reference).
