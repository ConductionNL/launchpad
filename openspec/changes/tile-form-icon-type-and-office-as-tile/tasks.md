# Tasks: tile-form-icon-type-and-office-as-tile

- [x] 1 Drop the Office kind and the "Office tiles" card from the Add widget dialog (`widgetPickerCards.js`, `WidgetPickerModal.vue`, `Views.vue` `addOfficePack`, `officeTiles.js`); vitest updated
- [x] 2 Edit from the right-click menu opens the tile form for every tile (`Views.vue` `handleContextMenuEdit`); vitest `ViewsPlacementActions.spec.js`
- [x] 3 Icon type Icon / URL / File with its own picker (`TileEditor.vue`); vitest `TileEditor.boardSync.spec.js`
- [x] 4 Title "Set up widget: App or link tile" under the kicker (`TileEditor.vue`); en + nl strings
- [ ] 5 e2e `tiles-form-board-sync.spec.ts` (icon type, right-click edit) and `office-tiles.spec.ts` (New document through the tile form) green live
  - Live 29 Nov (sandbox NC 34.0.6, MariaDB, Redis, APCu, php -S, OR main, development 72ccae18, 1 worker): `tiles-form-board-sync.spec.ts` 5/5 green (icon type, right-click edit, sort order, availability with `allow_local_remote_servers`, group move); `office-tiles.spec.ts` 1 passed, 1 skipped: the New document scenario needs an office app that registers a file creator (Nextcloud Office with a Collabora server), which the sandbox does not run. Left open for a rig with Nextcloud Office.
