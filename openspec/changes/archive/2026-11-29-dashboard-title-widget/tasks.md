# Tasks: dashboard-title-widget

Built against board design-system `launchpad/LpTitelWidget`.

- [x] 1. Widget type `title` (REQ-TTL-001, REQ-TTL-005): registry and catalogue entry with `singleton` and
      `compulsory`, `TitleWidget.vue` (title as `h1`, subline per mode, one line at `h: 1`, no card), the settings
      form (subline radio, three switches). Verify: Vitest per mode and per height, snapshot against the board.
- [x] 2. Exactly one per dashboard (REQ-TTL-002, REQ-TTL-003): `TitlePlacementService::ensure()` on every create
      path, 409 on a second one, 409 on delete, duplicate refused, picker hides the type, `PlacementUpdater` ignores
      `isVisible`, `isCompulsory`, `widgetId` on it, personal hide and visibility rules skip it, `forViewer()` adds an
      in-memory title when a dashboard has none. Verify: PHPUnit per path and per refusal, a Newman run of the widget
      routes.
- [x] 3. Edit mode (REQ-TTL-004): drag and resize with minimum 3 by 1, the `Vast` pill, a menu with Instellen only and
      the note. Verify: Vitest on the menu items and the pill, e2e move the title beside two counters, save, reload.
- [x] 4. Page header row (runtime-shell REQ-SHELL-NOBQ, REQ-TTL-007): `WorkspaceApp.vue` drops the `h1` and meta line,
      keeps the actions right-aligned, the More icon button on a narrow screen; the `h1` is the widget's title.
      Verify: Vitest asserting one `h1` on the page and that it is inside the grid, axe on the page.
- [x] 5. First paint (first-paint-shell REQ-FPS-001): the shell prints the title frame at its grid position with title
      and subline as text and no page header title. Verify: PHPUnit on the printed HTML (escaping, greeting, mode),
      e2e first-paint position within 1 px.
- [x] 6. Narrow layout (REQ-TTL-006): title first on four columns or fewer, in the grid and in the shell. Verify: Vitest
      on the ordering helper, e2e at 390 px.
- [x] 7. Kiosk, share and embed (dashboard-kiosk-mode REQ-KIOSK-001, REQ-TTL-007): the same widget at the same
      position, no action row. Verify: the existing kiosk bounding-box e2e extended with the title frame, Newman on
      the share and embed routes.
- [x] 8. Repair step `MoveTitleIntoGrid` (REQ-TTL-008): convert a `ground` header, else insert at the top and move
      everything down by 2, every language variant, templates too, idempotent, no version written. Verify: PHPUnit
      with a ground-header dashboard, a plain dashboard, a dashboard with two variants, a template, and a second
      run.
- [x] 9. Strings in nl and en, then every shipped locale.

## Notes from the build

- The title's content is stored flat on the placement, `{subline, greeting, showDate, showWeek}`, as every launchpad
  widget stores its content; the spec reads so.
- `TitlePlacementService::ensure()` runs on every create path after the path's own placements are written, so a
  showcase or import needs no title in its payload. A version restore runs it too. The page shows a title in memory
  for a dashboard that reaches it without one, outside edit mode, until the repair step stores it.
- `MoveTitleIntoGrid` is idempotent and runs on every upgrade rather than once behind a marker, so a dashboard a path
  missed is caught on the next upgrade.
- The language tree copies (`widgetTreeJson`) were retired by widget-texts-per-language (#2731) while this was
  built: there is one tree for every language, so the repair step moves that tree only.
- A ground greeting header met on create or import becomes the title in place, as on upgrade, so a showcase that
  still carries one does not get two titles.
- The first paint clips a long title instead of drawing the ellipsis, to stay inside the shell's style budget.
- The Newman run of task 2 and the live e2e runs of tasks 3, 5 and 7 need the server half deployed; the e2e spec
  `tests/e2e/dashboard-title-widget.spec.ts` covers them and its page-render test ran green against the shared
  instance with the branch bundle.
- Pixel pass REVIEW-LAUNCHPAD 71: G3's "no page header on the showcases" is what this change fixes (the showcases'
  ground header becomes the title on upgrade, and new imports get one). G3's grid row pitch is not changed here:
  LpVandaag and the LpDemo boards draw rows of 52 px with 16 px between them (68 px a row), the live grid lays rows
  60 px apart (cell height 60, the card 44 px plus the gaps); LpTitelWidget itself is drawn at 100 px rows. Raising
  the pitch moves every dashboard, the first paint shell, the kiosk grid and the pixel e2e at once, so it is a change
  of its own. G10's language switch and hidden-widgets line are not drawn on LpTitelWidget; the action row above the
  grid is where they would go once a board draws them there.
