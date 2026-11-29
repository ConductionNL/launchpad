# Delta: navigation-editor-org

## REMOVED Requirements

### Requirement: REQ-ONAV-001 Org navigation tree storage

**Reason**: the menu is a widget (review 29 Nov 2026, item 54); its tree lives in the Menu widget's content
(REQ-MENU-001). Board `LpBeheerNavigatie` is retired; boards `LpMenuWidget` and `LpMenuWidgetInstellen` replace it.

**Migration**: REQ-MENU-013 turns each `org-navigation/{lang}.json` into a Menu widget and renames the file to
`{lang}.migrated.json`; the files are removed only by the administrator.

### Requirement: REQ-ONAV-002 Admin read API with group filtering

**Reason**: the group filtering is REQ-MENU-012, applied to every render payload.

**Migration**: `GET /api/admin/org-navigation` answers 410 Gone with the migrated dashboard's uuid for one release,
then the route goes.

### Requirement: REQ-ONAV-003 Admin write API with validation

**Reason**: the tree is written through the widget placement like every widget; validation is REQ-MENU-002.

**Migration**: none; `PUT /api/admin/org-navigation` answers 410 Gone for one release.

### Requirement: REQ-ONAV-004 Global position setting

**Reason**: where the menu sits is where its widget sits on the dashboard. The stored position only steers the
migration (REQ-MENU-013).

**Migration**: `launchpad.org_navigation_position` is read once by the migration and then deleted.

### Requirement: REQ-ONAV-005 Vue panel rendering

**Reason**: no rail beside the dashboards; the Menu widget renders the tree (REQ-MENU-003 to REQ-MENU-005).

**Migration**: none.

### Requirement: REQ-ONAV-006 Icon resolution

**Reason**: duplicated by REQ-MENU-010.

**Migration**: none.

### Requirement: REQ-ONAV-007 Admin editor

**Reason**: the Organisation menu tab is gone (REQ-ADM-032); the editor is the widget's set-up dialog (REQ-MENU-009).

**Migration**: `#org-navigation` opens General with the line naming the dashboard the menu went to (REQ-ADM-032); the
footer settings move to a "Footer" card on General (REQ-MENU-013).

### Requirement: REQ-ONAV-008 Empty tree and no-visible-nodes handling

**Reason**: duplicated by REQ-MENU-011 and REQ-MENU-012.

**Migration**: none.

### Requirement: REQ-ONAV-009 Active item detection

**Reason**: duplicated by REQ-MENU-006.

**Migration**: none.

### Requirement: REQ-ONAV-010 Mobile responsive layout

**Reason**: the widget follows the dashboard grid on every width.

**Migration**: none.

### Requirement: REQ-ONAV-011 URL sanitisation and validation

**Reason**: duplicated by REQ-MENU-008 and REQ-MENU-002.

**Migration**: none.

### Requirement: REQ-ONAV-012 Internationalization

**Reason**: a Menu widget holds one tree; the migration makes one widget per language (REQ-MENU-013). The widget's own
strings are translated like every widget's.

**Migration**: `occ launchpad:copy-org-navigation` goes with the files.
