# Tasks: kiosk-playlist-transitions

Spec only. The build is a separate change, after this one and `admin-sections-one-pattern` merge.

- [x] 1. Storage and API (REQ-KIOSK-002): migration adding `transition` with default `fade`; validation of the enum;
      entries returned with `title`; order taken from the array. Verify: PHPUnit on create, update with a new order,
      refused transition, default transition.
- [ ] 2. (BUILT, cloud b-launchpad 29 Nov: dialog, store and Vitest done; Playwright keyboard-only reorder and save written in dashboard-kiosk-mode.spec.ts, not yet run live, so not ticked) Playlist dialog (REQ-KIOSKUI-001): `KioskPlaylistDialog.vue` in `src/dialogs/` in the dialog shell with the
      ordered list (handle, number, title select, seconds, Up, Down, Remove, Alt+arrow, live announcement), Add a
      dashboard with the round length, the four transition cards, the refresh select and the preload line. Verify:
      Vitest on reorder by button, by key and by drop, on the announced text, on the minimum dwell and on the payload;
      Playwright keyboard-only reorder and save.
- [ ] 3. (BUILT, fast lane 29 Nov: three cards, both tables, badge, maker name, Vitest and PHPUnit done; Playwright written in dashboard-show-on-a-screen.spec.ts, not yet run live, so not ticked) Kiosk tab (REQ-KIOSK-008): the three cards of `LpBeheerKiosk`, titles joined by " · ", Transition and
      Refresh columns, the screen links table, the tab badge. Verify: Playwright against the board's card titles and
      the absence of uuids.
- [ ] 4. (BUILT, cloud b-launchpad 29 Nov: src/utils/kioskTransition.js + keyed layers in KioskPlayerView, Vitest on the scheduler and the layer swap; Playwright preload / reduced-motion / build written in dashboard-kiosk-mode.spec.ts, not yet run live, so not ticked) Player (REQ-KIOSK-004, REQ-KIOSK-010): the off-screen preload layer with paused widgets, the four
      transitions, the reduced-motion path, the 3 s cap, the descriptor re-read on the refresh tick. Verify: Vitest on
      the transition scheduler (stagger, cap, reduced motion) and on the layer swap; Playwright with a two-entry
      playlist asserting no loading state at the switch and the instant path under `reducedMotion: 'reduce'`.
- [x] 5. (en and nl #2668; de, fr, es, it cloud b-launchpad 29 Nov, 41 strings each incl. 4 plurals. The other 30 shipped locales trail en by ~600 keys as before, with English as Nextcloud's fallback; they follow in the fleet-wide translation pass, like every archived change since Sept) Translations of every string of `LpBeheerKiosk` and `LpKioskAfspeellijst` (en, nl, every shipped locale).
- [ ] 6. Live check against both boards, then archive and sync the delta into
      `openspec/specs/dashboard-kiosk-mode/spec.md`.
