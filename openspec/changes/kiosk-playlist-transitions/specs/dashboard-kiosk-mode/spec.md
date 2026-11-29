# Delta: dashboard-kiosk-mode

## MODIFIED Requirements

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

### Requirement: An administrator manages kiosk playlists (REQ-KIOSKUI-001)

The Kiosk tab of the administration MUST list playlists and create, edit and revoke them in the dialog
`LpKioskAfspeellijst` (review 29 Nov 2026, items 55 to 57), in the one dialog shell: kicker "Kiosk", title "Edit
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

### Requirement: REQ-KIOSK-008 The administrator sees every screen link

The Kiosk tab (board `LpBeheerKiosk`) SHALL be three cards in the admin pattern (REQ-ADM-037): "Screen display" with the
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

#### Scenario: Refresh interval respects the clamp

@e2e exclude the flag-based view re-reads every 300 seconds (KIOSK_REFRESH_MS in src/utils/kioskMode.js), and neither the spec nor the product names any way to configure a refresh value for it, so the clamp clause has no input a test could drive; the 300-second constant is used by src/views/Views.vue

- GIVEN a flag-based kiosk view (`?kiosk=1`) with no playlist configuration
- WHEN the view initializes
- THEN the refresh interval MUST default to 300 seconds
- AND any configured value MUST be clamped to `[30, 86400]` before use

## ADDED Requirements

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
