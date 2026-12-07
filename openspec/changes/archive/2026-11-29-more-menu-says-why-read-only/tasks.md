# Tasks: more-menu-says-why-read-only

Spec only. The build is a separate change, after this one merges.

- [x] 1. Reason (REQ-SHELL-021): one pure helper that returns `null` or one of `shared`, `pinned`, `group`, `screen`
      from `canEdit`, the dashboard's `source`, the share's `permissionLevel` and the screen-view flag, in that
      precedence. Verify: Vitest on every combination, administrator included (no reason).
- [x] 2. Notice and actions (`DashboardMoreMenu.vue`, `moreMenuItems.js`): the notice directly under the This
      dashboard heading in the information style of board LpMeerAlleenLezen (`role="note"`, not a menu item, skipped
      by the arrow keys); This dashboard then lists only Copy link, Duplicate (own rule) and Download. Verify: Vitest
      on the menu per reason; owner's menu unchanged.
- [x] 3. Translations: the four texts in en and nl (and every shipped locale), from the board.
- [x] 4. Playwright: a non-admin member opens More on the shipped group dashboard and reads the group notice and
      exactly the three actions; a view-only share shows the shared notice. Live check against board
      LpMeerAlleenLezen, then archive and sync the delta into `openspec/specs/runtime-shell/spec.md`.

Built in #2590. Live 29 Nov 2026 on a sandbox Nextcloud 34 (SQLite): `tests/e2e/more-menu-read-only.spec.ts` 5/5
passed (group, shared to view, pinned, owner, arrow keys); the notice checked against board LpMeerAlleenLezen at 1440 px
(information style with icon, then Copy link, Duplicate and Download; Settings folded).
