# Tasks: menu-widget

Spec only. The build is a separate change, after this one, `admin-sections-one-pattern` task 1 and the boards merge.

- [x] 1. Content and validation (REQ-MENU-001, REQ-MENU-002): `id`, `openInNewTab` and `groupVisibility` per item,
      `title` on the widget; the server validator accepts them and keeps depth 3. Verify: PHPUnit on the validator,
      Vitest on the registry default.
      Server validator done (MenuService::validateItemFields, MenuServiceTest; absent fields still validate so old
      content saves). The registry default (title, style tree, no orientation) is in nextcloud-vue 2.260.0
      (nextcloud-vue#2492, CnMenuWidget/index.js, jest), which launchpad uses from its nc-vue bump.
- [x] 2. Server-side filter (REQ-MENU-012): `MenuItemFilter::forUser()` on every render payload (dashboard, kiosk,
      public share, embed, legacy bridge); full tree only through the edit read. Verify: PHPUnit per payload path with a
      reader in and out of the group, and with no user.
      Done: MenuItemFilter in ConditionalService::visiblePlacements(), the one hook every reader payload passes
      (DashboardPayloads::renderedPlacements for the dashboard page and first load, KioskService, PublicShareController,
      EmbedRenderService, PublicWidgetReadService); editors (canEdit) get the full tree. Menus inside containers and
      tabs are filtered too; content gains `hasGroupItems` for the groups line. MenuItemFilterTest.
- [ ] 3. Widget (REQ-MENU-001, REQ-MENU-003 to 008): the three styles as `LpMenuWidget` draws them, the title, the
      external-link icon for `openInNewTab`, the groups line. Verify: Vitest render per style; Playwright on the board's
      dashboard.
      Built in nextcloud-vue 2.260.0 (nextcloud-vue#2492: CnMenuWidget content title, openInNewTab target and icon,
      groups line from `hasGroupItems`; jest per style). Left: the Playwright run on the board's dashboard (task 8).
- [ ] 4. Configuration dialog (REQ-MENU-009): `CnMenuWidgetForm` with the row editor (handle, indent, icon, label,
      address, groups, row menu), drag and Alt+arrows with announcements, depth guards, Opmaak with the three style
      cards, the mark select, icons and open headings. Verify: Vitest on move, nest, lift, depth guard, announced text,
      payload; Playwright keyboard-only build of a three-level tree.
      Built in nextcloud-vue 2.260.0 (nextcloud-vue#2492 with menuTreeEdit.js: move, nest, lift, depth guard, announced
      text and payload under jest, 29 nl strings). Left: the Playwright keyboard-only build (task 8).
- [x] 5. Migration (REQ-MENU-013): the repair step and the occ command, one widget per non-empty language file onto
      the default group's dashboard or the unpublished fallback dashboard, files renamed, config key written,
      idempotent. Verify: PHPUnit with a two-language fixture, with position hidden, with no default dashboard, and a
      second run.
      Done: OrgMenuMigration + OrgMenuPlacer, repair step MigrateOrgNavigationToMenuWidget (post-migration, version
      bumped), `occ launchpad:migrate-org-menu`, OrgNavigationService::archiveTree(); OrgMenuMigrationTest. Side menus
      take 3 columns x 8 rows, a top bar the full width x 2 rows; overlapping widgets move down.
- [x] 6. Removal (REQ-ONAV-001 to 012 removed): the Organisation menu tab, panel, store, editor, position setting and
      routes go; `GET /api/admin/org-navigation` answers 410 with the dashboard uuid for one release; the footer card
      moves to General. Verify: PHPUnit on the 410; Playwright that no rail renders beside a dashboard and that
      `#org-navigation` opens General with the line naming the dashboard.
      Done: the tab, rail (OrgNavigationPanel/Item), store, editor, the shell's first load (initial-state key
      `orgNavigation`, REQ-INIT-007 removed) and the position and editor routes are gone.
      `GET`/`PUT /api/admin/org-navigation` answer 410 with `dashboardUuid`, `dashboardName`, `dashboardSlug` (the read
      keeps its action check, the write its administrator check). `#org-navigation` folds into General, which holds the
      Footer card and OrgMenuMovedNotice. AdminOrgNavigationControllerTest, OrgMenuMovedNotice.spec, e2e
      menu-widget-org-menu-removed.spec.ts. The stored position is still read by the migration; deleting it is left to
      the release that removes the 410 routes.
- [x] 7. Translations of every string of `LpMenuWidget` and `LpMenuWidgetInstellen` (en, nl, every shipped locale).
      Done: the widget and form strings are nextcloud-vue's (en and nl in nextcloud-vue#2492; its other locales carry
      only a stub catalogue and fall back to English). Launchpad's one new string, the line on General naming the
      dashboard, is in en, nl, de, fr, es and it; launchpad's other locales trail en and fall back to English.
- [ ] 8. Live check against both boards, then archive and sync the deltas into `openspec/specs/menu-widget/spec.md`
      and `openspec/specs/navigation-editor-org/spec.md` (the latter emptied of its removed requirements).
