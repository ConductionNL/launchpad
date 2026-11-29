# Delta: dashboard-kiosk-mode

## MODIFIED Requirements

### Requirement: REQ-KIOSK-001 Chrome-less Kiosk Render Flag

A chrome-less render of a dashboard, whether through the `kiosk=1` query flag on the authenticated single-dashboard
route or on the public-share render route, or through a screen link or playlist (REQ-KIOSK-003), MUST be the dashboard
page itself (boards `launchpad/LpVandaag`, `launchpad/LpWerkplek`), with two differences only (Ruben, 29 Nov 2026,
board `launchpad/LpKiosk`):

1. The Nextcloud top bar (`#header`) and app navigation MUST NOT be rendered.
2. Nothing MUST replace it: no kiosk bar, band or strip of launchpad's own, no clock, no dashboard name outside the
   dashboard's own title widget, no playlist position in words. A clock on a screen is the Clock widget the owner adds.

Everything else MUST be the same as on the dashboard page: the dashboard's title widget at its grid position with
its subline (dashboard-title-widget REQ-TTL-001, REQ-TTL-007, with the greeting and date where the dashboard has
them per `lpvandaag-start-page` and `first-paint-shell` REQ-FPS-001), the same grid with the same widgets in the same
order and the same columns, rows, spacing and card surfaces, on the page ground (runtime-shell REQ-SHELL-012), in the
same theme. The action row above the grid, edit, drag, resize and context-menu affordances, the More menu, the
Download button, the switcher and scrollbars MUST NOT be present, so the grid starts at the top. The only content
difference allowed is the sign-in state of a widget that needs a login (REQ-KIOSK-009). The flag changes no access
check. Escape reloads the same route without the flag, so the chrome comes back (Ruben, 21 Nov 2026).

#### Scenario: The screen link renders the dashboard page without the top bar
- GIVEN the dashboard "Vandaag" (slug `vandaag`) with its title widget, counters, Vandaag eerst, an announcement and
  the row Ongelezen mail, Agenda vandaag, Mijn zaken, Mijn werkpakketten, and an active screen link for it
- WHEN Pieter opens `/apps/launchpad/vandaag` signed in, and a screen opens `/apps/launchpad/kiosk/{token}` without a
  login, both at 1920 by 1080
- THEN the screen MUST show the same widgets, the title widget included, in the same DOM order as the dashboard page
- AND for every widget the bounding box relative to the grid's bounding box (left, top, width, height) MUST be equal
  within 1 px on both pages
- AND the screen MUST have no `#header` and no element of the kiosk player's own (no band, clock or position text)
- AND the title widget MUST read the same title on both pages

#### Scenario: Authenticated kiosk render hides all chrome
- GIVEN a logged-in user "display-lobby" with access to dashboard uuid `550e8400-e29b-41d4-a716-446655440001`
- WHEN they open the dashboard route with `?kiosk=1`
- THEN the view MUST render the dashboard page full-viewport, with its title widget and grid as without the flag
- AND the Nextcloud header and app navigation MUST NOT be rendered, and no bar of launchpad's own MUST replace them
- AND no edit, drag, resize, or context-menu affordances, More menu or Download button MUST be present in the DOM

#### Scenario: Public-share kiosk render
- GIVEN an active public share with token `vK9mP2qL7xR4nJ5tU8wS3cF6gH1jZ0bY` (per the `dashboard-public-share` capability)
- WHEN an unauthenticated client requests `GET /s/vK9mP2qL7xR4nJ5tU8wS3cF6gH1jZ0bY?kiosk=1`
- THEN the dashboard MUST render chrome-less exactly as in the authenticated kiosk case
- AND all public-share semantics (password gate, expiry, read-only enforcement) MUST apply unchanged

#### Scenario: Esc exits authenticated kiosk mode
- GIVEN a logged-in user viewing a dashboard with `?kiosk=1`
- WHEN they press the Escape key
- THEN the view MUST return to the normal (chrome-visible) dashboard route
- NOTE: The public playlist route (REQ-KIOSK-003) has no exit affordance; Esc applies to authenticated kiosk views only

#### Scenario: Kiosk flag does not weaken server-side authorization
- GIVEN user "bob" who has no access to dashboard uuid `550e8400-e29b-41d4-a716-446655440001`
- WHEN he opens that dashboard's route with `?kiosk=1`
- THEN the system MUST return the same authorization error as without the flag
- AND `kiosk=1` MUST be a pure presentation flag with no effect on any permission check

#### Scenario: Cursor hides on idle
- GIVEN any kiosk-mode render
- WHEN no pointer movement occurs for 10 seconds
- THEN the cursor MUST be hidden until the next pointer movement
