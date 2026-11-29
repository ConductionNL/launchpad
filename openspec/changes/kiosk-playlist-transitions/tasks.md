# Tasks: kiosk-playlist-transitions

Spec only. The build is a separate change, after this one and `admin-sections-one-pattern` merge.

- [x] 1. Storage and API (REQ-KIOSK-002): migration adding `transition` with default `fade`; validation of the enum;
      entries returned with `title`; order taken from the array. Verify: PHPUnit on create, update with a new order,
      refused transition, default transition.
- [x] 2. (BUILT, cloud b-launchpad 29 Nov; LIVE 29 Nov, live-launchpad-1 on NC 34.0.6 + MariaDB: REQ-KIOSKUI-001/002 6/6 x2, keyboard-only reorder and save green) Playlist dialog (REQ-KIOSKUI-001): `KioskPlaylistDialog.vue` in `src/dialogs/` in the dialog shell with the
      ordered list (handle, number, title select, seconds, Up, Down, Remove, Alt+arrow, live announcement), Add a
      dashboard with the round length, the four transition cards, the refresh select and the preload line. Verify:
      Vitest on reorder by button, by key and by drop, on the announced text, on the minimum dwell and on the payload;
      Playwright keyboard-only reorder and save.
- [x] 3. (BUILT, fast lane 29 Nov; LIVE 29 Nov, live-launchpad-1: dashboard-show-on-a-screen 7/7, Kiosk tab row titles joined by " · ", no uuid) Kiosk tab (REQ-KIOSK-008): the three cards of `LpBeheerKiosk`, titles joined by " · ", Transition and
      Refresh columns, the screen links table, the tab badge. Verify: Playwright against the board's card titles and
      the absence of uuids.
- [x] 4. (BUILT, cloud b-launchpad 29 Nov; LIVE 29 Nov, live-launchpad-1: REQ-KIOSK-004/010 preload, reduced-motion and build 3/3) Player (REQ-KIOSK-004, REQ-KIOSK-010): the off-screen preload layer with paused widgets, the four
      transitions, the reduced-motion path, the 3 s cap, the descriptor re-read on the refresh tick. Verify: Vitest on
      the transition scheduler (stagger, cap, reduced motion) and on the layer swap; Playwright with a two-entry
      playlist asserting no loading state at the switch and the instant path under `reducedMotion: 'reduce'`.
- [ ] 5. (PARTLY, cloud b-launchpad 29 Nov: en and nl done for the dialog and the tab, 41 strings incl. 4 plurals; the other shipped locales still open, like the ~600 keys they already trail) Translations of every string of `LpBeheerKiosk` and `LpKioskAfspeellijst` (en, nl, every shipped locale).
- [ ] 6. (LIVE CHECK DONE 29 Nov, live-launchpad-1: dialog brought to LpKioskAfspeellijst (720 px, row of handle, badge, select, seconds, icon buttons; transitions in two columns) and the Kiosk tab tables to LpBeheerKiosk (flex cells left the table layout; titles wrap); archive waits for task 5) Live check against both boards, then archive and sync the delta into
      `openspec/specs/dashboard-kiosk-mode/spec.md`.
