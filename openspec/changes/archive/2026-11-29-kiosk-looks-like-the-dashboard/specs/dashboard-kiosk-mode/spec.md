# Delta: dashboard-kiosk-mode

## MODIFIED Requirements

### Requirement: REQ-KIOSK-001 Chrome-less Kiosk Render Flag

A chrome-less render of a dashboard, whether through the `kiosk=1` query flag on the authenticated single-dashboard
route or on the public-share render route, or through a screen link or playlist (REQ-KIOSK-003), MUST be the dashboard
page itself (boards `launchpad/LpVandaag`, `launchpad/LpWerkplek`), with two differences only (Ruben, 29 Nov 2026,
board `launchpad/LpKiosk`):

1. The Nextcloud top bar (`#header`) and app navigation MUST NOT be rendered.
2. Nothing MUST replace it: no kiosk bar, band or strip of launchpad's own, no clock, no dashboard name outside the
   dashboard's own header, no playlist position in words. A clock on a screen is the Clock widget the owner adds.

Everything else MUST be the same as on the dashboard page: the dashboard's own page header (title, greeting and date
where the dashboard has them, per `lpvandaag-start-page` and `first-paint-shell` REQ-FPS-001), the same grid with the
same widgets in the same order and the same columns, rows, spacing and card surfaces, on the page ground
(runtime-shell REQ-SHELL-012), in the same theme. Edit, drag, resize and context-menu affordances, the More menu, the
Download button, the switcher and scrollbars MUST NOT be present. The only content difference allowed is the sign-in
state of a widget that needs a login (REQ-KIOSK-009). The flag changes no access check. Escape reloads the same route
without the flag, so the chrome comes back (Ruben, 21 Nov 2026).

#### Scenario: The screen link renders the dashboard page without the top bar
- GIVEN the dashboard "Vandaag" (slug `vandaag`) with a header row, counters, Vandaag eerst, an announcement and the
  row Ongelezen mail, Agenda vandaag, Mijn zaken, Mijn werkpakketten, and an active screen link for it
- WHEN Pieter opens `/apps/launchpad/vandaag` signed in, and a screen opens `/apps/launchpad/kiosk/{token}` without a
  login, both at 1920 by 1080
- THEN the screen MUST show the same widgets in the same DOM order as the dashboard page
- AND for every widget the bounding box relative to the grid's bounding box (left, top, width, height) MUST be equal
  within 1 px on both pages
- AND the screen MUST have no `#header` and no element of the kiosk player's own (no band, clock or position text)
- AND the dashboard's own page header MUST read the same title on both pages

#### Scenario: Authenticated kiosk render hides all chrome
- GIVEN a logged-in user "display-lobby" with access to dashboard uuid `550e8400-e29b-41d4-a716-446655440001`
- WHEN they open the dashboard route with `?kiosk=1`
- THEN the view MUST render the dashboard page full-viewport, with its own page header and grid as without the flag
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

### Requirement: REQ-KIOSK-003 Public Playlist Render with Rotation

An unauthenticated client MUST be able to render a playlist chrome-less via `GET /kiosk/{token}`, cycling through its
entries in order with each entry shown for its dwell time and looping indefinitely. Each entry MUST render as
REQ-KIOSK-001 says: the dashboard page without the Nextcloud top bar and without any bar of launchpad's own. The
rotation MUST have no visible bar, name, clock or countdown; the only sign of the rotation is the optional dot
indicator of REQ-KIOSKUI-003. Unknown or revoked tokens MUST return HTTP 404 without leaking whether the token ever
existed, and the route MUST share the `launchpad_share_access` brute-force throttle bucket with public-share renders.

#### Scenario: Render a valid playlist token
- GIVEN an active playlist with entries `[uuid-A @ 45 s, uuid-B @ 90 s]`
- WHEN an unauthenticated client requests `GET /kiosk/{token}`
- THEN the system MUST return the playlist descriptor and the first entry's read-only render payload
- AND the client MUST display `uuid-A` for 45 seconds, then `uuid-B` for 90 seconds, then loop back to `uuid-A`

#### Scenario: Every entry of the rotation is the dashboard page without a bar
- GIVEN an active playlist `[uuid-A @ 10 s, uuid-B @ 10 s]`, both dashboards readable by Pieter
- WHEN a screen opens `/kiosk/{token}` and the rotation has shown both entries
- THEN while each entry shows, the screen MUST have no `#header` and no band, clock, dashboard name or countdown of the
  kiosk player's own
- AND the widgets of that entry MUST be in the same order, with the same bounding boxes relative to the grid, as on that
  dashboard's own page at the same viewport
- AND the only element outside the grid MAY be the dot indicator of REQ-KIOSKUI-003

#### Scenario: Unknown or revoked token returns 404
- GIVEN a token that either never existed or belongs to a playlist with `revokedAt IS NOT NULL`
- WHEN `GET /kiosk/{token}` is requested
- THEN the system MUST return HTTP 404 in both cases with an identical response shape

#### Scenario: Playlist render is read-only

@e2e exclude no request a browser can issue is both a playlist bearer and a mutation: the read-only marker is PublicShareContext, request-scoped and set only inside KioskController::render(), and every mutation endpoint sent with nothing but the token is refused as unauthenticated (401) before that marker matters, so a passing test would prove the wrong thing; the marker is asserted by KioskControllerTest::testRenderReturns200AndMarksBearer and its refusal by PublicShareContextTest::testRequireMutableThrowsAfterMarkBearer, the same split as dashboard-public-share's read-only scenarios

- GIVEN a client rendering a playlist token
- WHEN any mutation endpoint (placement create, dashboard update/delete) is attempted with the playlist bearer context
- THEN the system MUST return HTTP 403, identically to public-share read-only enforcement (REQ-PSHR-006 of `dashboard-public-share`)

#### Scenario: Token scanning shares the public-share throttle bucket

@e2e exclude the `launchpad_share_access` bucket is IP-global, and playwright.config.ts runs every spec serially from one runner IP, so driving it to 429 would hand 429 to every later public-share and kiosk test in the job; that the kiosk 404 registers its attempt on the shared action is asserted by KioskControllerTest::testRenderReturns404WithThrottleOnUnknownToken (and the 429 path by PublicShareControllerTest::testUnlockReturns429WhenThrottled)

- GIVEN an IP that has already accumulated failed `launchpad_share_access` attempts via the `/s/{token}` route
- WHEN the same IP probes `/kiosk/{token}` with invalid tokens
- THEN the attempts MUST count against the same `launchpad_share_access` throttle bucket
- AND once the bucket limit is exceeded the system MUST return HTTP 429 with a `Retry-After` header

#### Scenario: Entry whose dashboard was deleted is skipped at render time
- GIVEN a playlist whose entry references a dashboard that has since been deleted
- WHEN the playlist is rendered
- THEN the system MUST omit that entry from the rotation (no error, no placeholder slot)
- AND the remaining entries MUST rotate normally

### Requirement: The kiosk screen shows where the playlist is (REQ-KIOSKUI-003)

The screen SHALL NOT say in words where the playlist is: no position text ("2 van 4"), no countdown to the next
dashboard, no bar. While a kiosk link plays a playlist of more than one dashboard, the screen MAY show a subtle dot
indicator in its bottom right corner: one small dot per entry of the rotation, the current entry's dot darker than the
others, with no text, no countdown and no background strip, drawn in a muted shade of the page's text colour so it does
not compete with the widgets. It SHALL NOT be a control, SHALL NOT take focus and SHALL be hidden from screen readers,
except for a polite announcement when the dashboard changes, naming the new one. A playlist of one dashboard, and so
every screen link (REQ-KIOSK-006), SHALL show no dots.

**Reason for the change** (Ruben, 29 Nov 2026, item 40): the kiosk bar goes and nothing replaces it; the screen is the
dashboard. The position line with its countdown was a bar in miniature. Board `launchpad/LpKiosk` draws four dots and
nothing else.

**Migration**: the position text, its countdown timer and its translations are removed from the kiosk player; the dots
stay as the indicator and keep `aria-hidden`; the polite announcement on a change stays. The e2e test that read "1 van
2" counts dots instead.

#### Scenario: The canteen screen

- **GIVEN** the playlist "Kantine" holds four dashboards of 30 seconds each, and the second is showing
- **WHEN** someone looks at the screen
- **THEN** the bottom right corner shows four dots with the second one darker
- **AND** the screen contains no text with the position or the seconds until the next dashboard
- **AND** the dots are `aria-hidden` and not focusable

#### Scenario: The screen reader hears the change

- **GIVEN** the same playlist advancing from "Nieuws" to "Kantine"
- **WHEN** the dashboard changes
- **THEN** a polite live region announces "Kantine"

#### Scenario: One dashboard

- **GIVEN** a playlist with one dashboard, or a screen link
- **THEN** the screen shows no dots and no position text

## ADDED Requirements

### Requirement: REQ-KIOSK-009 A widget that needs a login shows its sign-in state on a screen

On a chrome-less render without a signed-in reader (a screen link, a playlist, a public share with `kiosk=1`), a widget
that needs a login to show its content (a per-person widget such as mail, calendar, my cases or my work packages, and
any `nc-widget` that reads the viewer's own data) SHALL keep its place, size and card on the grid, SHALL keep its own
heading and meta line as on the dashboard page, and SHALL show in its body a calm sign-in state: a muted person icon,
the line "Meld je aan om dit te zien" ("Sign in to see this") and one line that says the widget shows the data of
whoever is signed in. It SHALL NOT show an error, a login form, a button or the data of any other person, and it SHALL
NOT be left out of the grid or collapsed, so the layout of the screen is the layout of the dashboard page. The text
SHALL be in the dashboard's language. A widget that does not need a login (news, weather, text, live data, tiles,
announcements for everyone; dashboard-public-share REQ-PSHR-011, REQ-PSHR-012) SHALL show its content as on the
dashboard page.

#### Scenario: Mail and My cases on the canteen screen

- **GIVEN** the dashboard "Vandaag" holds Ongelezen mail and Mijn zaken beside Agenda vandaag and Mijn werkpakketten,
  and has an active screen link
- **WHEN** a screen opens `/apps/launchpad/kiosk/{token}` without a login
- **THEN** the cards Ongelezen mail and Mijn zaken are at the same place and size as on `/apps/launchpad/vandaag`
  for Pieter, with the same headings
- **AND** each shows "Meld je aan om dit te zien" in its body and no mail, cases, error or login form

#### Scenario: A widget for everyone keeps its content

- **GIVEN** the same screen link
- **WHEN** the screen renders
- **THEN** the news, weather and text widgets show their content as on the dashboard page

#### Scenario: The layout does not shift

- **GIVEN** the same dashboard and screen link, both opened at 1920 by 1080
- **WHEN** the widgets of both pages are measured relative to the grid
- **THEN** the sign-in cards have the same bounding box as their counterparts on the dashboard page, within 1 px, and
  the widgets after them are not moved
