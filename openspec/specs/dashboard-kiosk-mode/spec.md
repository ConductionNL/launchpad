---
status: done
---

# dashboard-kiosk-mode Specification

## Purpose
Turns LaunchPad dashboards into unattended signage by rendering them chrome-less and full-viewport via a `kiosk=1` flag or a public playlist token. Users can build named playlists that rotate through multiple dashboards with per-entry dwell times, while kiosk surfaces refresh widget data in place and degrade gracefully on failure with skip-and-retry, last-known-content retention, neutral placeholders, and a watchdog to recover from stalls.

## Requirements

### Requirement: REQ-KIOSK-001 Chrome-less Kiosk Render Flag

A chrome-less render of a dashboard, whether through the `kiosk=1` query flag on the authenticated single-dashboard
route or on the public-share render route, or through a screen link or playlist (REQ-KIOSK-003), MUST be the dashboard
page itself (boards `launchpad/LpToday`, `launchpad/LpWorkspace`), with two differences only (Ruben, 29 Nov 2026,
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

### Requirement: REQ-KIOSK-002 Kiosk Playlist Management

Users MUST be able to create, list, update, and revoke kiosk playlists: named, ordered lists of dashboards with
per-entry dwell times, a transition and a page refresh interval, addressed by a unique URL-safe token. Creating or
updating a playlist MUST validate owner-or-admin permission for every referenced dashboard, because the playlist
token grants anonymous read access to them. The order of `entries` is the order of play. `transition` MUST be one of
`instant`, `fade`, `scroll`, `build` (default `fade`); any other value MUST be refused with HTTP 400.
`GET /api/kiosk/playlists` MUST return, per entry, the dashboard's `title` next to its `dashboardUuid`, so no client
has to show a uuid.

#### Scenario: Create a playlist
- GIVEN user "alice" owns dashboards `uuid-A` ("Vandaag") and `uuid-B` ("Kantine")
- WHEN she sends `POST /api/kiosk/playlists` with body
  ```json
  {
    "name": "Reception screens",
    "entries": [
      {"dashboardUuid": "uuid-A", "dwellSeconds": 45},
      {"dashboardUuid": "uuid-B", "dwellSeconds": 90}
    ],
    "transition": "build",
    "refreshSeconds": 300
  }
  ```
- THEN the system MUST create a playlist with a generated 64-byte URL-safe random `token` and `createdBy` set to "alice"
- AND return HTTP 201 with the playlist object including the computed public `url`, `transition: "build"` and the
  entries in the given order, each with its `title`

#### Scenario: Playlist creation rejects dashboards the creator may not share
- GIVEN user "bob" does NOT own dashboard `uuid-A` and is not an admin
- WHEN he sends `POST /api/kiosk/playlists` with an entry referencing `uuid-A`
- THEN the system MUST return HTTP 403
- AND no playlist MUST be created
- NOTE: The check runs per entry; a single unauthorized dashboard rejects the whole request

#### Scenario: Dwell and refresh values are clamped
- GIVEN a playlist creation request with `dwellSeconds: 2` on an entry and `refreshSeconds: 5`
- WHEN the request is processed
- THEN the system MUST clamp `dwellSeconds` to the range `[10, 86400]` and `refreshSeconds` to `[30, 86400]`
- AND the stored (clamped) values MUST be returned in the response

#### Scenario: An unknown transition is refused
- WHEN "alice" sends `POST /api/kiosk/playlists` with `"transition": "wipe"`
- THEN the system MUST return HTTP 400 naming `transition`
- AND no playlist MUST be created

#### Scenario: A playlist without a transition fades
- WHEN "alice" sends `POST /api/kiosk/playlists` without `transition`
- THEN the stored playlist MUST have `transition: "fade"`

#### Scenario: Update re-validates all entries
- GIVEN an existing playlist owned by "alice"
- WHEN she sends `PUT /api/kiosk/playlists/{id}` adding an entry for dashboard `uuid-C` that she does not own and is not admin of
- THEN the system MUST return HTTP 403
- AND the playlist MUST remain unchanged

#### Scenario: Update reorders
- GIVEN an existing playlist owned by "alice" with entries `[uuid-A, uuid-B]`
- WHEN she sends `PUT /api/kiosk/playlists/{id}` with entries `[uuid-B, uuid-A]`
- THEN the stored order MUST be `[uuid-B, uuid-A]` and the next `GET /kiosk/{token}` MUST play B first

#### Scenario: List own playlists
- GIVEN user "alice" has 2 active playlists and 1 revoked playlist
- WHEN she sends `GET /api/kiosk/playlists`
- THEN the system MUST return HTTP 200 with exactly her 2 active playlists
- AND an admin calling the same endpoint MUST receive all users' active playlists

#### Scenario: Revoke a playlist
- GIVEN an active playlist id=4 owned by "alice"
- WHEN she sends `DELETE /api/kiosk/playlists/4`
- THEN the system MUST set `revokedAt` (soft-delete) and return HTTP 204
- AND a non-owner non-admin sending the same request MUST receive HTTP 403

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
@e2e exclude covered by src/views/__tests__/KioskPlayerView.bare.spec.js (vitest: each entry of a two-dashboard rotation draws no header row, clock, countdown or dashboard name of the player's own, hands the grid the entry's placements in the dashboard's order with their grid boxes, and keeps the dot indicator as the only visible element beside the grids). Pixel-equal bounding boxes against the dashboard's own page need a browser and a running Nextcloud.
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

### Requirement: REQ-KIOSK-004 Periodic In-Place Widget Refresh

A kiosk view MUST re-fetch the visible dashboard's widget data every `refreshSeconds` (the playlist's setting, "Page
refresh" in the dialog; default 300 for flag-based kiosk views) and update widgets in place without a full page
reload. The same tick MUST re-read the playlist descriptor: a changed order, entry, dwell or transition applies at the
next switch, a revoked playlist shows the 404 state at once. The next entry of the rotation MUST be preloaded in full
(review 29 Nov 2026, item 56): the player reads it from `GET /kiosk/{token}/dashboards/{uuid}` about 5 seconds before
its turn and mounts it with its widgets off screen, paused, so that at the switch the next dashboard is already
rendered and no loading state, spinner or empty widget is visible. That route answers only for a dashboard that is
an entry of the playlist; an unknown or revoked token answers 404 and counts against the `launchpad_share_access`
throttle bucket, and a dashboard that is not an entry, or was deleted, answers the same 404 without a throttle
attempt (Ruben, 21 Nov 2026).

#### Scenario: The next dashboard is preloaded
- GIVEN a playlist of dashboards A and B with the fade transition, showing A
- WHEN about 5 seconds remain before B's turn
- THEN the player MUST have mounted B hidden and inert beside A
- AND at the switch B MUST appear complete, with no loading state, spinner or empty widget

#### Scenario: Widget data refreshes without page reload
- GIVEN a kiosk view displaying a dashboard with `refreshSeconds: 300`
- WHEN 300 seconds elapse
- THEN the view MUST re-fetch widget data and update the rendered widgets in place
- AND the document MUST NOT perform a full navigation or reload (no white flash)

#### Scenario: Rotation entries are fetched just-in-time
- GIVEN a playlist rotation about to advance from `uuid-A` to `uuid-B`, where `uuid-B` holds an image widget and a
  live data widget
- WHEN approximately 5 seconds remain on `uuid-A`'s dwell timer
- THEN the client MUST have fetched `uuid-B`'s render payload and mounted its widgets off screen, with the image loaded
  and the live value fetched
- AND at the switch `uuid-B` MUST appear complete in one frame, with no loading state in any widget

#### Scenario: A changed playlist applies at the next switch
- GIVEN a screen plays a playlist with `refreshSeconds: 60`
- WHEN an administrator saves the playlist with a new order
- THEN within 60 seconds the screen has re-read the playlist and the next switch follows the new order

@e2e exclude covered by src/views/__tests__/KioskPlayerView.spec.js 'REQ-KIOSK-002: a playlist saved with a new order is re-read and the next switch follows it' (vitest)

#### Scenario: Refresh interval respects the clamp

@e2e exclude the flag-based view re-reads every 300 seconds (KIOSK_REFRESH_MS in src/utils/kioskMode.js), and neither the spec nor the product names any way to configure a refresh value for it, so the clamp clause has no input a test could drive; the 300-second constant is used by src/views/Views.vue

- GIVEN a flag-based kiosk view (`?kiosk=1`) with no playlist configuration
- WHEN the view initializes
- THEN the refresh interval MUST default to 300 seconds
- AND any configured value MUST be clamped to `[30, 86400]` before use

### Requirement: REQ-KIOSK-005 Unattended Operation Resilience

Kiosk surfaces MUST degrade gracefully without human intervention: failed entries are
skipped and retried next loop, network loss retains last-known content with a reconnect
indicator, total failure shows a neutral placeholder (never an error page or stack
trace), and a watchdog restarts a stalled rotation.

#### Scenario: Failed entry is skipped and retried next loop
- GIVEN a playlist `[uuid-A, uuid-B, uuid-C]` where fetching `uuid-B` returns HTTP 500
- WHEN the rotation reaches `uuid-B` and the fetch has not succeeded within 10 seconds
- THEN the rotation MUST advance to `uuid-C` without displaying an error to the screen
- AND `uuid-B` MUST be retried on the next rotation loop

#### Scenario: Network loss retains last-known content
- GIVEN a kiosk view that has successfully rendered at least once
- WHEN the network becomes unreachable
- THEN the view MUST keep displaying the last successfully rendered content
- AND a small, unobtrusive reconnect indicator MUST be shown
- AND when a subsequent poll succeeds the indicator MUST disappear and normal refresh/rotation MUST resume automatically

#### Scenario: Total failure shows a neutral placeholder
- GIVEN a kiosk view where no entry has ever rendered successfully (e.g., cold start during an outage)
- WHEN all fetch attempts fail
- THEN the view MUST display a neutral branded placeholder with no technical error details, stack traces, or Nextcloud error pages
- AND the client MUST continue polling and recover automatically once a fetch succeeds

#### Scenario: Watchdog restarts a stalled rotation

@e2e exclude never built: src/views/KioskPlayerView.vue has no watchdog, and the kioskRotationEngine.js the archived tasks.md (task 6) describes never existed in git history; a stall cannot be induced from outside a player whose dwell timers work, so there is nothing a browser test can trigger. No unit test pins it

- GIVEN a playlist whose longest dwell is 90 seconds
- WHEN no rotation advance has occurred within 180 seconds (2 × max dwell)
- THEN the client MUST restart its rotation engine from the first available entry
- NOTE: A frozen screen is the worst failure mode for signage; the watchdog guarantees liveness even after unhandled client-side errors

---

### Requirement: An administrator manages kiosk playlists (REQ-KIOSKUI-001)

The Kiosk tab of the administration MUST list playlists and create, edit and revoke them in the dialog
`LpKioskPlaylist` (review 29 Nov 2026, items 55 to 57), in the one dialog shell: kicker "Kiosk", title "Edit
playlist" (nl "Afspeellijst bewerken") or "New playlist" (nl "Nieuwe afspeellijst"), close in line, footer Cancel and
Save (Create for a new one). The dialog MUST show:

1. Name, with the hint that this is the name on the Kiosk tab.
2. "Order" (nl "Volgorde"): one ordered list of the playlist's dashboards. Each row MUST show a drag handle, its
   position number, the dashboard's title in a select of the dashboards the caller may share (accessible name
   "Dashboard n"; never a uuid), "Seconds on screen" with the title in its accessible name, and the buttons Up, Down
   and Remove. The word "dashboard" MUST appear once per row. Up on the first row and Down on the last MUST be
   disabled. Dragging a row at its handle, pressing Up or Down, or pressing Alt with the arrow up or down on a focused
   row MUST move it and announce "Moved to position n of m" to assistive technology. Under the list: "Add a dashboard"
   and the length of one round ("One round takes 2 minutes and 10 seconds").
3. "Transition" (nl "Overgang"): four radio cards, Instant, Fade, Scroll and Build (REQ-KIOSK-010), with the line that
   whoever set reduced motion always gets Instant.
4. "Page refresh" (nl "Pagina verversen"): a select with Every minute, Every 5 minutes, Every 10 minutes, Every 30
   minutes and Every hour, writing `refreshSeconds`, with the hint that the screen re-reads the visible dashboard's
   data and applies changes to the playlist; beside it the line "Next dashboard: preloaded" (REQ-KIOSK-004).

A dwell below the minimum MUST be shown as the minimum and MUST NOT save.

#### Scenario: Create a lobby playlist

- **GIVEN** Ruben is an administrator and dashboards "Nieuws" and "Kantine" exist
- **WHEN** he opens New playlist, names it "Lobby", adds Nieuws for 30 seconds and Kantine for 20 seconds, picks
  Build, picks Every 5 minutes and chooses Create
- **THEN** the dialog closes and the playlist is listed with Nieuws · Kantine, Build, Every 5 min and a copyable link

#### Scenario: Names, not uuids

- **GIVEN** the dialog of a playlist with four dashboards
- **THEN** every row's select shows the dashboard's title and no row shows a uuid

#### Scenario: Reorder without a mouse

- **GIVEN** the dialog shows Vandaag, Nieuws, Kantine, Vacatures
- **WHEN** Ruben focuses the Kantine row and presses Alt+ArrowUp
- **THEN** the order is Vandaag, Kantine, Nieuws, Vacatures, the row keeps focus, and "Moved to position 2 of 4" is
  announced
- **AND** Save stores that order

#### Scenario: Reorder by dragging

- **GIVEN** the same dialog
- **WHEN** Ruben drags Vacatures by its handle above Vandaag
- **THEN** Vacatures is position 1 and the numbers of the other rows follow

#### Scenario: Dwell below the minimum

- **GIVEN** the same form
- **WHEN** he enters 5 seconds
- **THEN** the form shows the minimum of 10 seconds and does not save

### Requirement: The kiosk link plays the playlist without a login (REQ-KIOSKUI-002)

Opening `/kiosk/{token}` in a browser MUST show each dashboard of the playlist full screen for its dwell time in order, repeat from the start, and re-read the playlist on the refresh interval, with no login and no controls.

#### Scenario: Rotation

- **GIVEN** the "Lobby" playlist is Nieuws 30 seconds then Kantine 20 seconds
- **WHEN** a lobby screen opens the link
- **THEN** it shows Nieuws for 30 seconds, then Kantine for 20 seconds, then Nieuws again

#### Scenario: Revoked link

- **GIVEN** Ruben revoked the "Lobby" playlist
- **WHEN** the screen re-reads the playlist
- **THEN** it shows a message that the playlist is no longer available

#### Scenario: Network blip

- **GIVEN** the screen loses its connection for one minute
- **WHEN** the refresh interval passes
- **THEN** it keeps showing the last playlist and tries again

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

### Requirement: REQ-KIOSK-006 Show one dashboard on a screen from its Sharing tab

The Sharing tab of the dashboard settings (boards LpDashboardSettings, LpShare) SHALL have a block "Show on a
screen" ("Op een scherm tonen") for whoever may share the dashboard (dashboard-sharing REQ-SHARE-001, REQ-SHARE-014,
REQ-SHARE-015). Without a screen link the block SHALL offer "Create screen link"; with one it SHALL show the link
(`/apps/launchpad/kiosk/{token}`) with Copy and Revoke. Revoke SHALL ask for confirmation first.

A screen link SHALL be a kiosk playlist (REQ-KIOSK-002) of exactly that one dashboard, played at `/kiosk/{token}` like
every playlist (REQ-KIOSK-003, REQ-KIOSK-004, REQ-KIOSK-005, REQ-KIOSKUI-002), so it shows no position line
(REQ-KIOSKUI-003). A dashboard SHALL have at most one active screen link: creating one when one exists SHALL return the
existing link. The server SHALL check on every create and revoke request that the caller may share the dashboard, and
SHALL refuse with HTTP 403 otherwise, also for a dashboard that does not exist. A screen link SHALL NOT be turned into a
playlist of more dashboards: `PUT /api/kiosk/playlists/{id}` on a screen link SHALL answer HTTP 400. When the dashboard
is deleted its screen link SHALL be revoked.

#### Scenario: The owner puts a dashboard on the canteen screen

- **GIVEN** Pieter owns the dashboard "Kantine" and may share it
- **AND** the dashboard has no screen link
- **WHEN** he opens the dashboard settings, tab Sharing, and chooses Create screen link in Show on a screen
- **THEN** the block MUST show a link of the form `/apps/launchpad/kiosk/{token}` with Copy and Revoke
- **AND** opening that link in a browser without a login MUST show "Kantine" full screen, without controls and without
  a position line

#### Scenario: A second create returns the same link

- **GIVEN** "Kantine" has an active screen link
- **WHEN** Pieter sends `POST /api/dashboards/{uuid}/screen-link` again
- **THEN** the server MUST answer HTTP 200 with the existing token
- **AND** no second screen link MUST exist for "Kantine"

#### Scenario: The owner revokes the screen link

- **GIVEN** "Kantine" has an active screen link that a screen is playing
- **WHEN** Pieter chooses Revoke and confirms
- **THEN** the block MUST offer Create screen link again
- **AND** `GET /kiosk/{token}` with the old token MUST answer HTTP 404
- **AND** the screen MUST show that the playlist is no longer available (REQ-KIOSKUI-002)

#### Scenario: A reader of a shared dashboard cannot put it on a screen

- **GIVEN** Ella reads "Kantine" through a share and may not share it
- **WHEN** she opens the dashboard
- **THEN** she MUST NOT be offered Show on a screen
- **AND** a `POST /api/dashboards/{uuid}/screen-link` she sends MUST be refused with HTTP 403

#### Scenario: Sharing set to Nobody

- **GIVEN** the administrator set Sharing allowed for to Nobody (REQ-SHARE-015)
- **WHEN** Pieter, who is not an administrator, opens the Sharing tab of his own dashboard
- **THEN** the tab MUST NOT offer Create screen link
- **AND** a create request he sends MUST be refused with HTTP 403

@e2e exclude covered by src/components/Workspace/config/__tests__/SharingScreenLink.spec.js 'shows nothing to someone who may not share' (vitest) and ScreenLinkServiceTest::testCreateIsRefusedWhenTheSharingPolicyForbidsSharing (phpunit; OCSForbiddenException answers 403)

#### Scenario: A screen link does not grow into a rotation

@e2e exclude a back-door API call with no UI path; pinned by KioskServiceTest and the controller test for PUT on a screen link

- **GIVEN** "Kantine" has an active screen link
- **WHEN** anyone sends `PUT /api/kiosk/playlists/{id}` for it with a second dashboard
- **THEN** the server MUST answer HTTP 400 and the screen link MUST keep its one dashboard

#### Scenario: Deleting the dashboard revokes its screen link

- **GIVEN** "Kantine" has an active screen link
- **WHEN** Pieter deletes "Kantine"
- **THEN** the screen link MUST be revoked and `GET /kiosk/{token}` MUST answer HTTP 404

### Requirement: REQ-KIOSK-007 The administrator switches screen links on or off

The Kiosk tab of Launchpad's admin page (`/settings/admin/launchpad#kiosk`, admin-settings REQ-ADM-032) SHALL have a
switch "Allow showing dashboards on a screen" ("Dashboards op een scherm toestaan"), stored as the admin setting
`kiosk_screen_links_allowed`, on when not set. It SHALL be saved at once, like every admin setting (REQ-ASET-008).

With the switch off, the Sharing tab SHALL NOT offer Create screen link, and the server SHALL refuse a create request
with HTTP 403. Existing screen links SHALL keep playing until they are revoked; the Sharing tab SHALL still show an
existing link with Revoke, and a line that new screen links are switched off. The switch SHALL NOT affect playlists
made on the Kiosk tab (REQ-KIOSKUI-001), and it is separate from "Allow public links" (REQ-SHARE-015).

#### Scenario: The administrator switches screen links off

- **GIVEN** Noor is an administrator and screen links are allowed
- **WHEN** she switches off Allow showing dashboards on a screen on the Kiosk tab
- **THEN** `GET /api/admin/settings` MUST return the setting as off without a Save step
- **AND** when Pieter opens the Sharing tab of a dashboard without a screen link, the tab MUST NOT offer Create screen
  link
- **AND** a create request he sends MUST be refused with HTTP 403

#### Scenario: An existing screen link keeps playing

- **GIVEN** "Kantine" has an active screen link and Noor switched screen links off
- **WHEN** the canteen screen re-reads the playlist
- **THEN** it MUST keep showing "Kantine"
- **AND** Pieter's Sharing tab MUST show the link with Revoke and the line that new screen links are switched off

#### Scenario: Not set means on

- **GIVEN** an instance where `kiosk_screen_links_allowed` was never stored
- **WHEN** Pieter, who may share his dashboard, opens its Sharing tab
- **THEN** the tab MUST offer Create screen link

#### Scenario: Admin playlists are not affected

- **GIVEN** screen links are switched off
- **WHEN** Noor creates the playlist "Lobby" on the Kiosk tab
- **THEN** the playlist MUST be created with its link, as in REQ-KIOSKUI-001

### Requirement: REQ-KIOSK-008 The administrator sees every screen link

The Kiosk tab (board `LpAdminKiosk`) SHALL be three cards in the admin pattern (REQ-ADM-037): "Screen display" with the
switch of REQ-KIOSK-007 and its Save; "Playlists", a table with Name, Dashboards (the entries' titles joined by " · "),
Transition, Refresh ("Every 5 min"), Link with Copy, and the actions Edit and Revoke, ending in the primary button
"New playlist"; and "Screen links", a table of every active screen link with Dashboard, Made by, Since, Link with Copy
and Revoke, without Edit. `GET /api/kiosk/playlists` SHALL return `screenDashboardUuid` on each row, null for a
playlist made on the Kiosk tab, and `transition` and the entries' titles. An administrator SHALL be able to revoke any
screen link, and the dashboard's owner SHALL be able to revoke the screen link of their dashboard; anyone else SHALL be
refused with HTTP 403. Revoke asks first.

#### Scenario: Noor finds the canteen screen

- **GIVEN** Pieter made a screen link for "Kantine"
- **WHEN** Noor opens the Kiosk tab
- **THEN** the Screen links table MUST show a row with "Kantine", Pieter, the date, Copy and Revoke and without Edit,
  and the Playlists table MUST NOT show it

#### Scenario: Noor revokes it

- **GIVEN** the same row
- **WHEN** Noor chooses Revoke and confirms
- **THEN** the row MUST disappear, `GET /kiosk/{token}` MUST answer HTTP 404, and Pieter's Sharing tab MUST offer Create
  screen link again

### Requirement: REQ-KIOSK-009 A widget that needs a login shows its sign-in state on a screen

On a chrome-less render without a signed-in reader (a screen link, a playlist, a public share with `kiosk=1`), a widget
that needs a login to show its content (a per-person widget such as mail, calendar, my cases or my work packages, and
any `nc-widget` that reads the viewer's own data) SHALL keep its place, size and card on the grid, SHALL keep its own
heading and meta line as on the dashboard page, and SHALL show in its body a calm sign-in state: a muted person icon,
the line "Meld je aan om dit te zien" ("Sign in to see this") and one line that says the widget shows the data of
whoever is signed in. It SHALL NOT show an error, a login form, a button or the data of any other person, and it SHALL
NOT be left out of the grid or collapsed, so the layout of the screen is the layout of the dashboard page. A Nextcloud
widget whose app the instance does not have is not such a widget: the screen leaves it out and widens its row, as the
dashboard page does (widgets REQ-WDG-074). The text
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

### Requirement: REQ-KIOSK-010 The transition between dashboards

The kiosk player MUST switch from one entry to the next with the playlist's `transition` (review 29 Nov 2026, item
55):

- `instant` ("Instant", nl "Direct"): the next dashboard replaces the current one in one frame.
- `fade` ("Fade", nl "Vervagen"): the whole page cross-fades to the next dashboard over 400 ms.
- `scroll` ("Scroll", nl "Schuiven"): the current dashboard moves out to the left and the next moves in from the
  right over 500 ms.
- `build` ("Build", nl "Opbouwen"): the widgets of the current dashboard fade out one by one in grid order, each
  starting 60 ms after the previous one, and the widgets of the next dashboard fade in the same way, 250 ms per widget;
  the whole transition MUST NOT take longer than 3 s on any dashboard, so the stagger shrinks when there are many
  widgets.

When the screen's user agent asks for reduced motion (`prefers-reduced-motion: reduce`), every transition MUST behave
as `instant`. During a transition nothing MUST be clickable twice and no widget MUST re-fetch; the preloaded layer
(REQ-KIOSK-004) is the one that fades or moves in.

#### Scenario: Build staggers the widgets

- **GIVEN** a playlist with `transition: "build"` playing `uuid-A` (6 widgets) before `uuid-B` (4 widgets)
- **WHEN** `uuid-A`'s dwell ends
- **THEN** the six widgets of `uuid-A` start fading out 60 ms apart in grid order, and once the last one is gone the
  four widgets of `uuid-B` fade in 60 ms apart
- **AND** the whole switch takes under 3 s

#### Scenario: Reduced motion is instant

- **GIVEN** the same playlist on a screen whose user agent sets `prefers-reduced-motion: reduce`
- **WHEN** `uuid-A`'s dwell ends
- **THEN** `uuid-B` replaces `uuid-A` in one frame, with no fade and no movement

#### Scenario: Fade is one cross-fade

- **GIVEN** a playlist with `transition: "fade"`
- **WHEN** an entry's dwell ends
- **THEN** the page cross-fades to the preloaded next dashboard over about 400 ms and no element is shown twice

@e2e exclude covered by src/views/__tests__/KioskPlayerView.transitions.spec.js 'mounts the next dashboard hidden and inert 5 s before its turn, and that layer comes in' and 'fade keeps the leaving dashboard on top for 400 ms, then it goes' (vitest)
