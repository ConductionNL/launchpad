# Design: menu-widget

## Where it lives

The widget is `type: 'menu'` in `widgetRegistry.js`, rendered by `MenuWidget.vue` and configured by
`CnMenuWidgetForm` (nextcloud-vue) inside the widget set-up dialog (`widget-config-dialog-board`). The organisation
menu is `OrgNavigationService`, `OrgNavigationController`, `OrgNavigationPanel.vue`, `OrgNavigationEditor.vue` and the
store; all of that goes after the migration.

## Decisions

- D1. Content shape: `{title, items, style, orientation, showIcons, expandedByDefault, activeItemHighlight}`; an item
  is `{id, label, url, icon, openInNewTab, groupVisibility, children}`. `id` is a uuid so the editor can move rows
  without losing identity; `groupVisibility: null` means everyone. The validator (REQ-MENU-002) accepts the two new
  item fields and keeps the depth limit of 3.
- D2. Filtering is server-side: the render payload of a dashboard (`GET /api/dashboards/{uuid}/render` and the kiosk
  and public-share payloads) passes menu content through `MenuItemFilter::forUser()`, which drops items whose
  `groupVisibility` does not intersect the reader's groups, and their children. The editor (the owner) gets the full
  tree through the placement read used by edit mode, which already checks edit rights. On a public screen or share
  (no user) only items with `groupVisibility: null` remain.
- D3. Editor rows: one `<ol>` with `aria-level` per row, as `LpMenuWidgetInstellen` draws: handle, indent of 28 px per
  level, icon picker button (REQ-MENU-010), label field, address field with placeholder "Address, empty for a heading",
  `NcSelect` of groups (shows "Everyone" when null), row menu with Up, Down, Level up, Level down, Add item below,
  Open in new tab (checked state) and Remove. Drag with `vuedraggable` nested lists; keyboard: Alt+ArrowUp/Down moves
  among siblings, Alt+ArrowRight nests under the previous sibling, Alt+ArrowLeft lifts to the parent's level; every
  move announces "Moved to position n of m under <parent>" through `aria-live`. Level down and Add item below are
  disabled when the result would exceed depth 3.
- D4. Styles keep their content ids: `tree` (board "Tree", nl "Boom"), `dropdown` (board "Bar", nl "Balk"),
  `megamenu` (board "Mega menu"). Orientation is dropped from the form: tree is vertical, bar and mega menu are
  horizontal; the stored `orientation` stays for old content and is ignored by the form.
- D5. Migration: a repair step (`MigrateOrgNavigationToMenuWidget`, run by `occ launchpad:migrate-org-menu` and once on
  upgrade) reads `org-navigation/{lang}.json`. Per non-empty file it creates one Menu widget placement whose items are
  the tree (ids, labels, urls, icons, openInNewTab and groupVisibility copied one to one; `groupVisibility` is already
  group ids), style `tree` for position left and right, `dropdown` for top, title "Organisation menu" in that language
  (with the language name appended when more than one file is non-empty). Target: the default group's default
  dashboard (the row "Default group" on the Group dashboards tab; today "Today"), placed at the top left spanning the
  first column for left, the first row full width for top, the last column for right; the grid makes room as it does
  in edit mode. If the position was `hidden`, or no default dashboard exists, the widget goes on a new unpublished
  group dashboard "Organisation menu" of the admin group, so nothing becomes visible and nothing is lost. The step
  renames each file to `{lang}.migrated.json`, writes the dashboard uuid and placement id to the app config key
  `org_navigation_migrated`, and logs them. It is idempotent: a second run with no `{lang}.json` does nothing.
- D6. After the step, the `#org-navigation` fragment opens General with the line that names the dashboard
  (REQ-ADM-032), and `GET /api/admin/org-navigation` answers 410 Gone with the same dashboard uuid for the one release
  the old client might still call it; then the routes go.
- D7. The footer settings (contact, e-mail, links, disclaimer) of the former tab move to a "Footer" card on General,
  same keys, same endpoints.

## Risks

- A dashboard rendered through the legacy widget bridge or an embed does not pass through the render payload filter;
  D2 names every payload builder and the build adds a test per path.
- The default group's dashboard may be read-only for most people; the widget is placed by the migration as the
  dashboard's owner, so no permission check fires.
