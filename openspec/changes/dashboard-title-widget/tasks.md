# Tasks: dashboard-title-widget

Spec only. The build is a separate change after this one and the board (design-system `launchpad/LpTitelWidget`)
merge.

- [ ] 1. Widget type `title` (REQ-TTL-001, REQ-TTL-005): registry and catalogue entry with `singleton` and
      `compulsory`, `TitleWidget.vue` (title as `h1`, subline per mode, one line at `h: 1`, no card), the settings
      form (subline radio, three switches). Verify: Vitest per mode and per height, snapshot against the board.
- [ ] 2. Exactly one per dashboard (REQ-TTL-002, REQ-TTL-003): `TitlePlacementService::ensure()` on every create
      path, 409 on a second one, 409 on delete, duplicate refused, picker hides the type, `PlacementUpdater` ignores
      `isVisible`, `isCompulsory`, `widgetId` on it, personal hide and visibility rules skip it, `forViewer()` adds an
      in-memory title when a dashboard has none. Verify: PHPUnit per path and per refusal, a Newman run of the widget
      routes.
- [ ] 3. Edit mode (REQ-TTL-004): drag and resize with minimum 3 by 1, the `Vast` pill, a menu with Instellen only and
      the note. Verify: Vitest on the menu items and the pill, e2e move the title beside two counters, save, reload.
- [ ] 4. Page header row (runtime-shell REQ-SHELL-NOBQ, REQ-TTL-007): `WorkspaceApp.vue` drops the `h1` and meta line,
      keeps the actions right-aligned, the More icon button on a narrow screen; the `h1` is the widget's title.
      Verify: Vitest asserting one `h1` on the page and that it is inside the grid, axe on the page.
- [ ] 5. First paint (first-paint-shell REQ-FPS-001): the shell prints the title frame at its grid position with title
      and subline as text and no page header title. Verify: PHPUnit on the printed HTML (escaping, greeting, mode),
      e2e first-paint position within 1 px.
- [ ] 6. Narrow layout (REQ-TTL-006): title first on four columns or fewer, in the grid and in the shell. Verify: Vitest
      on the ordering helper, e2e at 390 px.
- [ ] 7. Kiosk, share and embed (dashboard-kiosk-mode REQ-KIOSK-001, REQ-TTL-007): the same widget at the same
      position, no action row. Verify: the existing kiosk bounding-box e2e extended with the title frame, Newman on
      the share and embed routes.
- [ ] 8. Repair step `MoveTitleIntoGrid` (REQ-TTL-008): convert a `ground` header, else insert at the top and move
      everything down by 2, every language variant, templates too, idempotent, no version written. Verify: PHPUnit
      with a ground-header dashboard, a plain dashboard, a dashboard with two variants, a template, and a second
      run.
- [ ] 9. Strings in nl and en, then every shipped locale.
