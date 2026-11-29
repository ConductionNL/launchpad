# Tasks: user-tour-teaches-the-dashboards

- [x] 1. Manifest (`src/manifest.json`): tour version 3 with the steps open-more, switch, favourite, create and edit,
      each on its More menu control; favourite, create and edit optional; open-more and edit advance on a click on
      their target. Verify: Vitest `src/__tests__/workspaceTour.spec.js`.
- [x] 2. More menu (`LaunchpadMoreMenu.vue`, `favouriteDashboards.js`, `StartPageMenu.vue`, `utils/tourHold.js`):
      while a tour is on screen the menu stays open on an outside click and opens with the full list; every star
      carries `data-walkthrough-id="launchpad-more-menu-star"`. Verify: Vitest on the menu, the fold and the helper.
- [x] 3. Translations: the new titles, bodies and tasks in nl; the four old tour strings removed.
- [x] 4. Playwright (`tests/e2e/runtime-shell.spec.ts`): a first visit walks all five steps on the real controls,
      More stays open, choosing Edit enters edit mode and ends the tour.
- [x] 5. Sync the delta into `openspec/specs/runtime-shell/spec.md` and archive.
