# Tasks: grid-row-pitch-follows-the-boards

- [x] 1. Workspace grid at 68 px rows (REQ-GRID-012): `CELL_HEIGHT`, Views.vue `:cellHeight`, `--launchpad-cell-height`,
      the drop outline and new-widget sizing. Verify: Vitest on `useGridManager` and the drop spot; Playwright
      `grid-layout-defects.spec.ts` measures a four-row item.
- [x] 2. First paint at the same pitch (REQ-GRID-012): the frames in `templates/index.php` sit on 68 px rows, and
      `firstViewport` judges the first screen by the same pitch.
- [x] 3. Kiosk, share and embed (REQ-GRID-012): the kiosk grid draws 52 px rows with 16 px between them, share and embed
      rows are at least 52 px.
- [x] 4. Header presets (REQ-HDR-009): the starting rows of a preset follow the 68 px row. Verify: the header e2e reads
      the row size from the grid.
