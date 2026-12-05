# Design: kiosk-playlist-transitions

## Where it lives

The playlist is `KioskPlaylist` (entity, mapper, `KioskController`), edited by `KioskPlaylistDialog.vue` on the Kiosk
tab and played by `KioskPlayerView.vue` with `src/utils/kioskMode.js`. The dialog moves into the dialog shell
(`CnDialog`); the player gains a transition layer and a preload slot.

## Decisions

- D1. Storage: `oc_launchpad_kiosk_playlists` gains `transition VARCHAR(16) NOT NULL DEFAULT 'fade'`. Entries keep
  their order as the array order in the existing JSON column; no per-entry position column. `refreshSeconds` keeps
  its column and its clamp `[30, 86400]`; the dialog offers 60, 300, 600, 1800 and 3600 and shows any other stored
  value as "Every n seconds".
- D2. Dialog: one `<ol>` of entries; each row is handle, position number, `NcSelect` of the dashboards the caller may
  share (label "Dashboard n", the option is the dashboard's title, with "made by <owner>" as the option's hint when two
  titles are equal), `NcTextField type="number"` "Seconds on screen for <title>", icon buttons Up, Down and Remove.
  Drag with `vuedraggable` (already a dependency for the grid); keyboard: Alt+ArrowUp / Alt+ArrowDown on a focused row
  moves it, and the row announces "Moved to position n of m" through an `aria-live` region. Up on the first and Down
  on the last row are disabled, as the board draws.
- D3. Transition as four radio cards (the radio-card component of `LpAankondigingBewerken` Soort, shared in
  nextcloud-vue); the Build card's hint names the staggered per-widget fade.
- D4. Player: the next entry is fetched 5 s before its turn as today (REQ-KIOSK-004) and now also mounted off-screen
  (`visibility: hidden; position: absolute`) with its widgets, so images, iframes and widget data are resolved before
  the switch. At the switch the layers swap: `instant` swaps the classes; `fade` cross-fades the two layers over
  400 ms; `scroll` translates the current layer out to the left and the next in from the right over 500 ms; `build`
  fades the current layer's widgets out one by one (60 ms apart, in grid order) and the next layer's widgets in the same
  way, 250 ms per widget. `@media (prefers-reduced-motion: reduce)` and `transition === 'instant'` take the same code
  path: no animation, one frame.
- D5. The page refresh (`refreshSeconds`) re-reads the playlist descriptor and the visible entry's data in place, as
  REQ-KIOSK-004 says; a changed playlist (entries, order, transition) applies at the next switch, a revoked one shows
  the 404 state at once.
- D6. Kiosk tab: the switch card, the playlists table (Name, Dashboards as titles joined by " · ", Transition,
  Refresh as "Every 5 min", Link with Copy, Edit and Revoke) and the screen links table (Dashboard, Made by, Since,
  Link with Copy, Revoke). The badge on the Kiosk tab counts the playlists.

## Risks

- Mounting the next dashboard off-screen doubles the widget instances for a few seconds; widgets that poll (live
  data, Talk) start their timers on mount. Preloaded widgets get `paused` until shown, which the widget host already
  supports for hidden tabs.
- `build` on a dashboard with 40 widgets takes 2.4 s per direction; the stagger is capped so the whole transition
  never exceeds 3 s.
