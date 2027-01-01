---
status: done
---

# Admin Settings Specification

## Purpose

Admin settings provide Nextcloud administrators with global configuration options for the LaunchPad app. These settings control system-wide behavior such as whether users can create their own dashboards, how many dashboards they can have, default permission levels for new dashboards, and default grid configuration. Settings are stored as key-value pairs in a dedicated database table and are applied as defaults or constraints across the entire LaunchPad installation.

## Data Model

### Admin Settings (oc_launchpad_admin_settings)
Settings are stored as key-value pairs:
- **id**: Auto-increment integer primary key
- **settingKey**: Unique string identifier for the setting (STRING)
- **settingValue**: JSON-encoded string value (STRING, nullable). Values are stored via `json_encode()` and retrieved via `json_decode()`.
- **updatedAt**: Timestamp (DATETIME)

### Defined Settings

| Setting Key (DB) | API Response Key | Type | Default | Description |
|------------------|------------------|------|---------|-------------|
| `allow_user_dashboards` | `allowUserDashboards` | boolean | `false` | Whether non-admin users can create their own personal dashboards. Admins MUST opt in (REQ-ASET-003). |
| `allow_multiple_dashboards` | `allowMultipleDashboards` | boolean | `true` | Whether users can have more than one dashboard |
| `default_permission_level` | `defaultPermissionLevel` | string | `add_only` | Default permission level for user-created dashboards |
| `default_grid_columns` | `defaultGridColumns` | integer | `12` | Default number of grid columns for new dashboards |
| `link_create_file_extensions` | `linkCreateFileExtensions` | `string[]` | `["txt","md","docx","xlsx","csv","odt"]` | Extensions the link-button widget's "create file" action may create (REQ-LBN-004). An empty stored list resolves to the default. |
| `default_share_permission_level` | `defaultSharePermissionLevel` | string | `add_only` | Org-wide default permission for a new share (dashboard-sharing spec) |
| `forced_share_groups` | `forcedShareGroups` | `string[]` | `[]` | Groups every new dashboard is force-shared with (dashboard-sharing spec) |
| `sharing_allowed_groups` | `sharingAllowedGroups` | `string[]` | `[]` | Groups whose members may share a dashboard; empty means everyone may (dashboard-sharing REQ-SHARE-014) |
| `sharing_recipient_scope` | `sharingRecipientScope` | string | `everyone` | Whom a dashboard may be shared with: `everyone`, or `shared-groups` (only people and groups the sharer shares a group with). Anything else reads as `everyone` (dashboard-sharing REQ-SHARE-014). |
| `legacy_widget_bridge_enabled` | `legacyWidgetBridgeEnabled` | boolean | `false` | Whether the workspace reads Nextcloud's widget registry (legacy-widget-bridge spec) |
| `max_dashboards_per_user` | `maxDashboardsPerUser` | integer | `0` | Personal dashboard quota per user, `0` = unlimited (REQ-QUOTA-001) |
| `max_widgets_per_dashboard` | `maxWidgetsPerDashboard` | integer | `0` | Placement quota per dashboard, `0` = unlimited (REQ-QUOTA-001) |
| `quicksearch_fallback_target` | `quicksearchFallbackTarget` | string | `none` | Quick-search no-match fallback: `none`, `unified-search` or an https URL template (REQ-QSEARCH-004). A stored value that no longer validates reads as `none`. |
| `group_order` | n/a (separate `/api/admin/groups` endpoints) | `string[]` (JSON) | `[]` | Ordered list of Nextcloud group IDs that are "active" for LaunchPad workspace routing (REQ-ASET-012). Read via `AdminSettingsService::getGroupOrder()`; written via `setGroupOrder()`. Corrupt JSON resolves to `[]`. |

NOTE: The DB stores settings with snake_case keys, but the API response returns camelCase keys. The factory default for `defaultPermissionLevel` is `add_only` (Dashboard::PERMISSION_ADD_ONLY), NOT `full`. The API update endpoint accepts each setting under the key the GET response uses (`defaultPermissionLevel`, `allowUserDashboards`, `allowMultipleDashboards`, `defaultGridColumns`, `linkCreateFileExtensions`) and under its short parameter name (`defaultPermLevel`, `allowUserDash`, `allowMultiDash`, `defaultGridCols`, `linkCreateFileExts`). When both arrive in one body the short name wins. See REQ-ASET-002.

## Requirements

### Requirement: Retrieve Admin Settings (REQ-ASET-001)

Administrators MUST be able to retrieve all current admin settings via the API. The endpoint returns a flat JSON object with the thirteen settings listed under Defined Settings, each under its API response key. `group_order` is not among them; it has its own endpoints (REQ-ASET-012).

#### Scenario: Get all settings with defaults
- GIVEN no admin settings have been explicitly configured (fresh installation)
- WHEN the admin sends GET /api/admin/settings
- THEN the system MUST return HTTP 200 with all thirteen settings at their default values:
  ```json
  {
    "defaultPermissionLevel": "add_only",
    "allowUserDashboards": false,
    "allowMultipleDashboards": true,
    "defaultGridColumns": 12,
    "linkCreateFileExtensions": ["txt", "md", "docx", "xlsx", "csv", "odt"],
    "defaultSharePermissionLevel": "add_only",
    "forcedShareGroups": [],
    "sharingAllowedGroups": [],
    "sharingRecipientScope": "everyone",
    "legacyWidgetBridgeEnabled": false,
    "maxDashboardsPerUser": 0,
    "maxWidgetsPerDashboard": 0,
    "quicksearchFallbackTarget": "none"
  }
  ```
- NOTE: `allowUserDashboards` defaults to `false` (REQ-ASET-003) — admins MUST opt in to personal dashboard creation.

#### Scenario: Get settings after modification
- GIVEN the admin has set `allowUserDashboards` to `false`
- WHEN the admin sends GET /api/admin/settings
- THEN the response MUST carry `"allowUserDashboards": false`
- AND the other twelve keys MUST still be present with their current values

#### Scenario: Non-admin user retrieves settings
- GIVEN a regular user "alice"
- WHEN she sends GET /api/admin/settings
- THEN the system MUST return HTTP 403
- AND admin settings MUST NOT be exposed to non-admin users

#### Scenario: Settings used by non-admin endpoints
- GIVEN the admin has set `allowUserDashboards` to `false`
- WHEN user "alice" sends POST /api/dashboard (to create a dashboard)
- THEN the system MUST internally check the `allowUserDashboards` setting via `PermissionService::canCreateDashboard()`
- AND the non-admin user MUST NOT need to call GET /api/admin/settings to experience the effect

#### Scenario: Settings response format consistency
- GIVEN the admin has configured various settings at different times
- WHEN GET /api/admin/settings is called
- THEN the response MUST always return exactly the thirteen keys listed under Defined Settings: `defaultPermissionLevel`, `allowUserDashboards`, `allowMultipleDashboards`, `defaultGridColumns`, `linkCreateFileExtensions`, `defaultSharePermissionLevel`, `forcedShareGroups`, `sharingAllowedGroups`, `sharingRecipientScope`, `legacyWidgetBridgeEnabled`, `maxDashboardsPerUser`, `maxWidgetsPerDashboard`, `quicksearchFallbackTarget`
- AND no additional keys MUST be present in the response
- NOTE: This scenario said "exactly four keys" long after the response had grown to twelve. The list above is taken from `AdminSettingsService::getSettings()`; a key added there MUST be added here and to the Defined Settings table.
- AND the response MUST be a flat JSON object (no nesting), except `leaverHandover`, which is `{manager, fallbackUid}` (REQ-SHARE-016)
- NOTE: Other capabilities added keys since (`filterTelemetryEnabled`, `tileAllowedSchemes`, `ssoLaunchTemplates`, `announcementEditorGroups`, `officeNetworks`, `currentAddress`, `currentAddressInOfficeNetworks`, `pinnedCommunities`, `defaultAppEnabled`, `sharingAllowed`, `publicLinksAllowed`, `leaverHandover`); `AdminSettingsServiceTest::testGetSettingsReturnsExactlyTheDocumentedKeysAtTheirDefaults` and `tests/e2e/admin-settings-api.spec.ts` pin the full list

#### Scenario: The retired content storage key is not returned
- GIVEN an instance that still holds a `content_storage` row written by the retired setup-wizard storage step
- WHEN the admin sends GET /api/admin/settings
- THEN the response MUST NOT contain `launchpad.content_storage`
- AND the stored row MUST stay unread (decision 131)

#### Scenario: The retired start-page key is not returned
- GIVEN an instance where `start_page_without_navigation` may still be stored from when the option existed (runtime-shell REQ-SHELL-009)
- WHEN the admin sends a PUT /api/admin/settings that still carries `"startPageWithoutNavigation": true`
- THEN the PUT MUST answer 200 and store nothing for that key
- AND a following GET /api/admin/settings MUST NOT contain `startPageWithoutNavigation`

### Requirement: Update Admin Settings (REQ-ASET-002)

Administrators MUST be able to update individual or multiple admin settings in a single PUT request.

#### Scenario: Update a single boolean setting
- GIVEN the admin wants to disable user dashboard creation
- WHEN they send PUT /api/admin/settings with body `{"allowUserDash": false}`
- THEN the system MUST update the `allowUserDashboards` setting to `false`
- AND the response MUST return HTTP 200 with `{"status": "ok"}`
- NOTE: The update endpoint accepts a setting under the key GET returns (`allowUserDashboards`, `allowMultipleDashboards`, `defaultGridColumns`, `linkCreateFileExtensions`, `defaultPermissionLevel`) as well as under its short parameter name (`allowUserDash`, `allowMultiDash`, `defaultGridCols`, `linkCreateFileExts`, `defaultPermLevel`). The response returns `{"status": "ok"}`, NOT the full settings object.
- NOTE: Until launchpad#605 this endpoint accepted ONLY the short names. Nextcloud leaves a parameter it cannot bind at its default, every one of these defaults to null, and null means "not supplied", so a caller that sent the GET keys wrote nothing and was still answered `{"status": "ok"}`. This note used to describe that as the contract.

#### Scenario: A settings object read from GET can be written back through PUT
- GIVEN the admin reads GET /api/admin/settings
- WHEN they change one value and send it back under the same key, for example PUT with body `{"allowUserDashboards": false}` or `{"defaultGridColumns": 8}`
- THEN the system MUST store the new value
- AND a following GET MUST return it
- AND this MUST hold for each of `allowUserDashboards`, `allowMultipleDashboards`, `defaultGridColumns`, `linkCreateFileExtensions` and `defaultPermissionLevel`

#### Scenario: Both spellings in one body resolve to the short one
- GIVEN the admin sends PUT /api/admin/settings with body `{"allowUserDash": true, "allowUserDashboards": false}`
- WHEN the settings are updated
- THEN `allowUserDashboards` MUST be `true`
- NOTE: The short name is the documented parameter and the one the admin UI sends, so an alias MUST NOT override it.

#### Scenario: Update multiple settings at once
- GIVEN the admin wants to change several settings
- WHEN they send PUT /api/admin/settings with body:
  ```json
  {
    "allowUserDash": true,
    "allowMultiDash": false,
    "defaultGridCols": 8
  }
  ```
- THEN the system MUST update all three specified settings
- AND settings not included in the request MUST remain unchanged

#### Scenario: Update with invalid permission level value
- GIVEN the admin sends PUT /api/admin/settings with body `{"defaultPermLevel": "super_admin"}`
- THEN the system MUST return HTTP 400 with a validation error (`{"error": "<message>"}`)
- AND only `view_only`, `add_only`, and `full` MUST be accepted for this setting, under either spelling
- AND nothing in the request MUST be stored

#### Scenario: Update with invalid grid columns value
- GIVEN the admin sends PUT /api/admin/settings with body `{"defaultGridCols": 0}`
- THEN the system MUST return HTTP 400 with a validation error (`{"error": "<message>"}`)
- AND `defaultGridCols` MUST be a whole number from 1 to 24
- AND nothing in the request MUST be stored

#### Scenario: Update with invalid boolean value
- GIVEN the admin sends PUT /api/admin/settings with body `{"allowUserDash": "maybe"}`
- THEN the system MUST return HTTP 400 with a validation error (`{"error": "<message>"}`)
- AND boolean settings MUST only accept `true` or `false` (also as `0`, `1`, `"0"`, `"1"`, `"true"`, `"false"`)
- AND nothing in the request MUST be stored
- NOTE: Nextcloud casts a bool parameter before the controller sees it, so `AdminController` checks the raw request value

#### Scenario: Non-admin cannot update settings
- GIVEN a regular user "alice"
- WHEN she sends PUT /api/admin/settings with any body
- THEN the system MUST return HTTP 403
- AND no settings MUST be modified
- NOTE: Admin-only access is enforced because the AdminController does NOT have a `#[NoAdminRequired]` attribute

#### Scenario: Update with unknown setting key
- GIVEN the admin sends PUT /api/admin/settings with body `{"unknownSetting": "value"}`
- THEN the system MUST ignore the unknown key (unrecognized parameters are simply not matched to method arguments)
- AND known settings MUST NOT be affected

### Requirement: Allow User Dashboards Setting — runtime gating + envelope (REQ-ASET-003)

The setting `allow_user_dashboards` (boolean stored as `'0'` / `'1'`, default `'0'`) MUST gate every endpoint that **creates** a personal (`type='user'`) dashboard. Read endpoints, update endpoints, and existing personal dashboards MUST remain accessible regardless of the flag's value. Toggling the flag MUST NOT mutate any dashboard records.

The endpoints listed below MUST evaluate the flag at request time and, when it equals `'0'`, MUST return HTTP 403 with response body `{status: 'error', error: 'personal_dashboards_disabled', message: <translated string>}`:

- `POST /api/dashboard` (when payload omits `type` or sets `type='user'`)
- `POST /api/dashboards/{uuid}/fork` (always — fork target is always `type='user'`; the route itself is owned by the `fork-current-as-personal` capability and inherits this gating)

Endpoints that MUST NOT check the flag (so existing personal dashboards remain functional):

- `GET /api/dashboards/visible`
- `GET /api/dashboard/{id}`
- `PUT /api/dashboard/{id}` (existing personal dashboard updates)
- `DELETE /api/dashboard/{id}` (users can still clean up their old personal dashboards)
- `POST /api/dashboard/active`
- `POST /api/dashboard/{id}/activate`
- All `group_shared` and `admin_template` endpoints

Admins MAY always create dashboards regardless of the flag (the `PermissionService::canCreateDashboard()` companion check is layered defense-in-depth; admins bypass it through their group membership).

#### Scenario: Flag off blocks personal dashboard creation
- GIVEN admin setting `allow_user_dashboards = '0'`
- WHEN user "alice" sends `POST /api/dashboard` with body `{"name": "My Test"}`
- THEN the system MUST return HTTP 403 with `{status: 'error', error: 'personal_dashboards_disabled', message: 'Personal dashboards are not enabled by your administrator'}`
- AND no row MUST be inserted into `oc_launchpad_dashboards`

#### Scenario: Flag off blocks fork
- GIVEN admin setting `allow_user_dashboards = '0'`
- AND alice can read group-shared dashboard `S`
- WHEN she sends `POST /api/dashboards/{S.uuid}/fork`
- THEN the system MUST return HTTP 403 with the same `personal_dashboards_disabled` error envelope

#### Scenario: Flag off does not break existing personal dashboards
- GIVEN alice has 2 existing personal dashboards `P1`, `P2`
- AND admin toggles `allow_user_dashboards` from `'1'` to `'0'`
- WHEN alice opens the workspace page
- THEN `P1` and `P2` MUST still appear in `GET /api/dashboards/visible`
- AND alice MUST be able to `PUT /api/dashboard/{P1.id}` and `DELETE` them
- AND alice MUST be able to set either as her active dashboard via `POST /api/dashboard/active`
- AND only `POST /api/dashboard` and fork endpoints MUST return 403

#### Scenario: Toggling does not destructively mutate data
- GIVEN alice has 1 personal dashboard `P1` (active)
- AND admin toggles `allow_user_dashboards` to `'0'` and back to `'1'`
- THEN `P1` MUST still exist with all original fields and placements
- AND `P1.isActive` MUST still be `1` (unchanged)
- AND no rows in `oc_launchpad_dashboards` or `oc_launchpad_widget_placements` MUST have been touched

#### Scenario: Default value when setting is missing
- GIVEN a fresh LaunchPad install with no row for `allow_user_dashboards` in `oc_launchpad_admin_settings`
- WHEN any code reads the setting (via `DashboardService::getAllowUserDashboards()`, `PermissionService::canCreateDashboard()`, or `AdminSettingsService::getSettings()`)
- THEN it MUST evaluate to `false` (creation blocked) — the secure default

#### Scenario: Admins can always create dashboards
- GIVEN `allow_user_dashboards` is set to `false`
- WHEN a Nextcloud admin sends POST /api/dashboard with body `{"name": "Admin Dashboard"}`
- THEN the system MUST allow the creation
- AND the admin setting MUST NOT restrict admin users

#### Scenario: Frontend hides create affordance when disabled
- GIVEN `allow_user_dashboards` is set to `false`
- WHEN user "alice" views the LaunchPad workspace
- THEN the "Create dashboard…" entry in `DashboardConfigMenu` MUST NOT be rendered
- AND the empty-state "Create dashboard" button in `Views.vue` MUST NOT be rendered
- AND the empty-state description MUST read "Personal dashboards are not enabled by your administrator"
- AND if the call is invoked anyway (stale UI, direct API call) the backend MUST still return the 403 `personal_dashboards_disabled` envelope (defense in depth)

### Requirement: Allow Multiple Dashboards Setting (REQ-ASET-004)

When `allow_multiple_dashboards` is false, users MUST be limited to one dashboard.

#### Scenario: Second dashboard creation blocked
- GIVEN `allowMultipleDashboards` is set to `false`
- AND user "alice" already has 1 dashboard
- WHEN she sends POST /api/dashboard with body `{"name": "Second Dashboard"}`
- THEN the system MUST return HTTP 403 with a message indicating multiple dashboards are not allowed
- AND no dashboard MUST be created

#### Scenario: First dashboard creation allowed
- GIVEN `allowMultipleDashboards` is set to `false`
- AND user "bob" has no dashboards
- WHEN he sends POST /api/dashboard with body `{"name": "My Dashboard"}`
- THEN the system MUST allow the creation (this is his first dashboard)
- AND the response MUST return HTTP 201

#### Scenario: Multiple dashboards allowed (default)
- GIVEN `allowMultipleDashboards` is set to `true` (default)
- AND user "alice" already has 3 dashboards
- WHEN she sends POST /api/dashboard with body `{"name": "Fourth Dashboard"}`
- THEN the system MUST allow the creation
- AND the response MUST return HTTP 201

#### Scenario: Existing dashboards preserved when setting is disabled
- GIVEN user "alice" has 3 dashboards
- AND the admin sets `allow_multiple_dashboards` to `false`
- WHEN alice views her dashboards via GET /api/dashboards
- THEN all 3 existing dashboards MUST still be returned
- AND alice MUST NOT be able to create additional dashboards
- AND alice MUST be able to delete dashboards to get down to 1

#### Scenario: A new template makes no copy when a member opens LaunchPad
- GIVEN `allowMultipleDashboards` is set to `false`
- AND user "alice" has 1 dashboard
- AND a new admin template targets the group of alice and of "bob", who has never opened LaunchPad
- WHEN alice and bob open LaunchPad
- THEN the system MUST NOT create a dashboard from the template for either of them: opening LaunchPad never copies a template (admin-templates REQ-TMPL-025), whatever this setting says
- AND alice MUST keep exactly her 1 dashboard
- AND a member who wants the template starts from it through New from a template (REQ-TMPL-025); an admin who wants it on the copies members already carry uses re-sync (REQ-RESYNC-001)

### Requirement: Default Permission Level Setting (REQ-ASET-005)

The `defaultPermissionLevel` setting MUST be applied as a fallback when resolving effective permission levels. The factory default is `add_only` (Dashboard::PERMISSION_ADD_ONLY).

#### Scenario: Default permission level applied to new dashboard
- GIVEN `defaultPermissionLevel` is set to `add_only`
- WHEN user "alice" sends POST /api/dashboard with body `{"name": "My Dashboard"}`
- THEN the created dashboard MUST have `permissionLevel: "full"` (user-created dashboards use `DashboardFactory::create()` which hardcodes `PERMISSION_FULL`)
- AND the `defaultPermissionLevel` admin setting acts as a fallback in `PermissionService::getEffectivePermissionLevel()` only when the dashboard's own `permissionLevel` is empty

#### Scenario: Factory default permission (add_only)
- GIVEN `defaultPermissionLevel` is at its factory default of `add_only`
- WHEN `PermissionService::getEffectivePermissionLevel()` is called for a dashboard with no `permissionLevel` set and no `basedOnTemplate`
- THEN the effective level MUST resolve to `add_only` (the admin default)
- NOTE: The factory default is `add_only` (Dashboard::PERMISSION_ADD_ONLY), NOT `full`

#### Scenario: Default permission does not affect template copies
- GIVEN `defaultPermissionLevel` is set to `view_only`
- AND an admin template exists with `permissionLevel: "full"`
- WHEN a user receives a copy of that template
- THEN the copy MUST have `permissionLevel: "full"` (from the template)
- AND the global default MUST NOT override the template's permission level

#### Scenario: Admin can override default for individual templates
- GIVEN `defaultPermissionLevel` is set to `add_only`
- WHEN the admin creates a template with `permissionLevel: "full"`
- THEN the template MUST have `permissionLevel: "full"`
- AND the global default MUST NOT constrain template configuration

#### Scenario: Permission resolution chain
- GIVEN a dashboard with `basedOnTemplate: 42` and the template has `permissionLevel: "add_only"`
- WHEN `PermissionService::getEffectivePermissionLevel()` is called
- THEN the system MUST check in order: (1) source template's `permissionLevel`, (2) dashboard's own `permissionLevel`, (3) admin default setting
- AND the first non-empty value in the chain MUST be returned

### Requirement: Default Grid Columns Setting (REQ-ASET-006)

The `defaultGridColumns` setting MUST be applied to new dashboards when no explicit gridColumns is specified. The admin page offers it as a select of 6, 8 and 12 columns.

#### Scenario: Default grid columns applied
- GIVEN `defaultGridColumns` is set to `8`
- WHEN user "alice" sends POST /api/dashboard with body `{"name": "My Dashboard"}`
- THEN the created dashboard MUST have `gridColumns: 8`

#### Scenario: Explicit grid columns overrides default
- GIVEN `defaultGridColumns` is set to `8`
- WHEN user "alice" sends POST /api/dashboard with body `{"name": "My Dashboard", "gridColumns": 12}`
- THEN the created dashboard MUST have `gridColumns: 12` (explicit value takes precedence)

#### Scenario: Default grid columns for template copies
- GIVEN `defaultGridColumns` is set to `8`
- AND an admin template exists with `gridColumns: 12`
- WHEN a user receives a copy of that template
- THEN the copy MUST have `gridColumns: 12` (from the template)
- AND the global default MUST NOT override the template's grid configuration

### Requirement: Settings Persistence (REQ-ASET-007)

Admin settings MUST be persisted across server restarts and app updates.

#### Scenario: Settings survive server restart
- GIVEN the admin has configured `allowUserDashboards: false`
- WHEN the Nextcloud server is restarted
- THEN GET /api/admin/settings MUST still return `allowUserDashboards: false`
- AND the setting MUST NOT revert to its default value

#### Scenario: Settings survive app update
- GIVEN the admin has configured custom settings
- WHEN the LaunchPad app is updated to a new version
- THEN all previously configured settings MUST be preserved
- AND new settings introduced in the update MUST use their default values

#### Scenario: Factory reset behavior
- GIVEN the admin wants to reset all settings to defaults
- WHEN they send PUT /api/admin/settings with all default values:
  ```json
  {
    "allowUserDash": true,
    "allowMultiDash": true,
    "defaultPermLevel": "add_only",
    "defaultGridCols": 12
  }
  ```
- THEN all settings MUST be reset to their factory defaults
- AND the response MUST confirm the update

### Requirement: Admin Settings UI (REQ-ASET-008)

The admin settings MUST be the Launchpad entry of Nextcloud's administration settings, `/settings/admin/launchpad`,
rendered by Nextcloud's settings framework (REQ-ADM-036). The General tab follows board LpAdminGeneral (decision 28 Nov
2026): its settings are cards, each with its own Save button at its foot, and a change is stored only when that card's
Save is pressed. "Launchpad as default app" is a card of its own. Hints sit under the fields they explain. The two
specced settings the board does not draw (recording filter use, default grid columns) live in the "Default settings"
card.

#### Scenario: Admin settings page is registered

- **GIVEN** a Nextcloud admin user
- **WHEN** they navigate to Settings > Administration
- **THEN** a "Launchpad" entry MUST appear in the admin settings navigation
- **AND** clicking it MUST display the Launchpad admin settings at `/settings/admin/launchpad`, with Nextcloud's admin
  menu on the left

#### Scenario: Regular user cannot access admin settings page

- **GIVEN** a regular Nextcloud user who holds no delegated Launchpad setting
- **WHEN** they navigate to Settings
- **THEN** the "Launchpad" entry MUST NOT appear in their settings navigation
- **AND** opening `/settings/admin/launchpad` directly MUST NOT render any Launchpad setting

#### Scenario: Settings form layout

- **GIVEN** the admin opens the Launchpad admin settings on the General tab
- **THEN** the page MUST display, after the version card:
  - A toggle for "Allow user dashboards" (on/off)
  - A toggle for "Allow multiple dashboards" (on/off)
  - A dropdown for "Default permission level" (view_only, add_only, full)
  - A select for "Default grid columns" offering 6, 8 and 12
- **AND** each setting MUST show its current value
- **AND** the "Default settings" card MUST end in a Save button
- **AND** a separate "Launchpad as default app" card MUST hold the "Open LaunchPad after signing in" switch and its own
  Save button

#### Scenario: A change is stored with its card's Save

- **GIVEN** the admin opens the Launchpad admin settings
- **WHEN** the admin switches "Allow user dashboards" off
- **THEN** the page MUST NOT send anything yet
- **WHEN** the admin presses the "Default settings" card's Save
- **THEN** the page MUST send that card's settings to PUT /api/admin/settings, without the default-app switch
- **AND** GET /api/admin/settings MUST reflect the change

### Requirement: Settings Impact on Existing Data (REQ-ASET-009)

Admin settings changes MUST only affect future operations and MUST NOT retroactively modify existing dashboards.

#### Scenario: Changing default permission level does not modify existing dashboards
- GIVEN user "alice" has a dashboard with `permissionLevel: "full"`
- WHEN the admin changes `defaultPermissionLevel` to `view_only`
- THEN alice's existing dashboard MUST retain `permissionLevel: "full"`
- AND the new default MUST only apply to dashboards created after the change

#### Scenario: Changing grid columns default does not modify existing dashboards
- GIVEN user "alice" has a dashboard with `gridColumns: 12`
- WHEN the admin changes `defaultGridColumns` to `8`
- THEN alice's existing dashboard MUST retain `gridColumns: 12`
- AND only newly created dashboards MUST use the new default of `8`

#### Scenario: Disabling user dashboards does not delete existing dashboards
- GIVEN 50 users each have personal dashboards
- WHEN the admin sets `allowUserDashboards` to `false`
- THEN all 50 existing dashboards MUST be preserved
- AND users MUST continue to access their existing dashboards
- AND only new dashboard creation MUST be blocked

### Requirement: Settings Concurrency (REQ-ASET-010)

Concurrent admin settings updates MUST be handled safely.

#### Scenario: Simultaneous updates from two admin sessions
- GIVEN admin user A sets `allowUserDash: false` at the same time admin user B sets `allowMultiDash: false`
- WHEN both PUT requests are processed
- THEN each setting MUST be independently updated without data loss
- AND the final state MUST reflect both changes (last-write-wins per individual setting key)

#### Scenario: Rapid successive updates
- GIVEN the admin clicks Save multiple times quickly
- WHEN multiple PUT requests are sent in rapid succession
- THEN the system MUST process each request independently
- AND the final state MUST reflect the last request's values

### Requirement: Settings API Error Handling (REQ-ASET-011)

The settings API MUST return consistent error responses for various failure scenarios.

#### Scenario: Database connection failure during settings retrieval
- GIVEN the database is temporarily unavailable
- WHEN the admin sends GET /api/admin/settings
- THEN the system MUST return HTTP 500 with an error message
- AND the error MUST NOT expose internal database details

#### Scenario: Database connection failure during settings update
- GIVEN the database is temporarily unavailable
- WHEN the admin sends PUT /api/admin/settings with valid data
- THEN the system MUST return HTTP 500 with an error message
- AND no partial updates MUST be persisted

#### Scenario: Empty request body for update
- GIVEN the admin sends PUT /api/admin/settings with an empty body `{}`
- WHEN the request is processed
- THEN the system MUST return HTTP 200 with `{"status": "ok"}`
- AND no settings MUST be modified (all parameters are null, so no updates are applied)

### Requirement: Group order setting (REQ-ASET-012)

The system MUST persist an ordered list of Nextcloud group IDs as the global setting `group_order` (JSON `string[]`, default `[]`). The order MUST be preserved exactly as provided. The setting determines which groups are "active" for LaunchPad workspace routing (REQ-TMPL-012). Corrupt or unparseable JSON in the database MUST resolve to `[]` at read time without throwing — the resolver and admin UI MUST never see a fatal error from a malformed value.

#### Scenario: Persist ordered list

- GIVEN admin sends `POST /api/admin/groups` with body `{"groups": ["engineering", "all-staff", "marketing"]}`
- THEN the setting `group_order` MUST be persisted as the JSON string `["engineering","all-staff","marketing"]`
- AND a subsequent `GET /api/admin/groups` MUST return the same order in `active`

#### Scenario: Empty list clears active groups

- GIVEN admin sends `POST /api/admin/groups` with body `{"groups": []}`
- THEN the setting MUST be persisted as `[]`
- AND `resolvePrimaryGroup` MUST return `'default'` for every user (per REQ-TMPL-012)

#### Scenario: Replace-wholesale, not merge

- GIVEN current `group_order = ["a", "b", "c"]`
- WHEN admin sends `POST /api/admin/groups` with body `{"groups": ["c", "b"]}`
- THEN the setting MUST become exactly `["c", "b"]`
- AND `"a"` MUST be removed (no implicit merge)

#### Scenario: Corrupt DB JSON falls back to empty array

- GIVEN the row `group_order` exists in `oc_launchpad_admin_settings` with `setting_value = '{not-json'`
- WHEN any caller invokes `AdminSettingsService::getGroupOrder()`
- THEN the method MUST return `[]`
- AND MUST NOT throw an exception
- AND `GET /api/admin/groups` MUST return `active: []` in this state

#### Scenario: Default when setting absent

- GIVEN no `group_order` row has ever been written to `oc_launchpad_admin_settings`
- WHEN `AdminSettingsService::getGroupOrder()` is called
- THEN it MUST return `[]` (factory default)

### Requirement: List groups for admin UI (REQ-ASET-013)

The system MUST expose `GET /api/admin/groups` returning `{active: [id…], inactive: [id…], allKnown: [{id, displayName}…]}`:

- `active`: the persisted `group_order` list (in admin-chosen order, preserved exactly).
- `inactive`: every Nextcloud group ID NOT in `active`, sorted by display name (case-insensitive).
- `allKnown`: full descriptor list (`{id, displayName}`) for every Nextcloud group currently known, so the UI can render display names without a second round-trip.

Stale IDs (present in `active` but no longer in Nextcloud) MUST remain in `active` so the admin can see and remove them, but MUST NOT appear in `allKnown` (no display name available). The UI is expected to render stale IDs with a "(removed)" affix.

#### Scenario: Lists are disjoint and exhaustive

- GIVEN Nextcloud has groups `["a", "b", "c", "d"]` and `group_order = ["b", "d"]`
- WHEN admin sends `GET /api/admin/groups`
- THEN the response MUST be `{active: ["b", "d"], inactive: ["a", "c"], allKnown: [{id:"a",displayName:"..."}, {id:"b",displayName:"..."}, {id:"c",displayName:"..."}, {id:"d",displayName:"..."}]}`
- AND `active ∪ inactive` MUST equal the set of IDs in `allKnown`
- AND `active ∩ inactive` MUST be empty

#### Scenario: Order in `active` matches admin-chosen order

- GIVEN `group_order = ["zebra", "alpha", "marigold"]`
- WHEN admin sends `GET /api/admin/groups`
- THEN `active` MUST be exactly `["zebra", "alpha", "marigold"]` (no alphabetical re-sort)
- AND `inactive` MUST be sorted alphabetically by `displayName`

#### Scenario: Empty group_order — all groups inactive

- GIVEN `group_order = []` and Nextcloud has groups `["a", "b"]`
- WHEN admin sends `GET /api/admin/groups`
- THEN `active` MUST be `[]`
- AND `inactive` MUST contain both `"a"` and `"b"`

#### Scenario: Stale group IDs surface in active list

- GIVEN `group_order = ["deleted-group", "engineering"]` and Nextcloud no longer has `"deleted-group"`
- WHEN admin sends `GET /api/admin/groups`
- THEN the response's `active` MUST still include `"deleted-group"` (so admin can see and remove it)
- AND `allKnown` MUST NOT include it (no display name to show)
- AND `inactive` MUST NOT include it
- NOTE: The UI SHOULD render stale IDs with a "(removed)" affix.

### Requirement: Admin guard and payload validation (REQ-ASET-014)

`POST /api/admin/groups` MUST be admin-only (`IGroupManager::isAdmin`). Non-admins MUST receive HTTP 403 with no side effects. `GET /api/admin/groups` MUST also be admin-only because the inactive list reveals every group on the system.

The `POST` payload MUST be validated:
- Top-level `groups` key MUST exist and MUST be a JSON array.
- Every element MUST be a non-empty string.
- Duplicate IDs in the payload MUST be deduplicated (first occurrence wins, preserving order).
- Validation failures MUST return HTTP 400 with no side effects on the persisted setting.

Unknown (not currently in Nextcloud) IDs MUST NOT cause validation failure — they are tolerated and persisted (per REQ-ASET-013 stale-ID handling).

#### Scenario: Non-admin POST rejected

- GIVEN user "alice" who is not an administrator
- WHEN she sends `POST /api/admin/groups` with any body
- THEN the system MUST return HTTP 403
- AND the persisted `group_order` MUST be unchanged

#### Scenario: Non-admin GET rejected

- GIVEN user "alice" who is not an administrator
- WHEN she sends `GET /api/admin/groups`
- THEN the system MUST return HTTP 403

#### Scenario: Missing `groups` key rejected

- GIVEN admin sends `POST /api/admin/groups` with body `{}`
- THEN the system MUST return HTTP 400
- AND the persisted `group_order` MUST be unchanged

#### Scenario: Non-string element rejected

- GIVEN admin sends `POST /api/admin/groups` with body `{"groups": ["engineering", 42, "marketing"]}`
- THEN the system MUST return HTTP 400
- AND the persisted `group_order` MUST be unchanged

#### Scenario: Duplicate IDs deduplicated

- GIVEN admin sends `POST /api/admin/groups` with body `{"groups": ["a", "b", "a", "c"]}`
- THEN the persisted `group_order` MUST be exactly `["a", "b", "c"]` (first occurrence kept, duplicates removed)
- AND the response MUST be HTTP 200

#### Scenario: Unknown IDs accepted

- GIVEN admin sends `POST /api/admin/groups` with body `{"groups": ["does-not-exist", "engineering"]}`
- AND `"does-not-exist"` is not a known Nextcloud group
- THEN the request MUST succeed (HTTP 200)
- AND `group_order` MUST be persisted as `["does-not-exist", "engineering"]`

### Requirement: Initial-state mirror of the allow-user-dashboards flag (REQ-ASET-015)

The current value of `allow_user_dashboards` MUST be pushed as initial state `allowUserDashboards: bool` on every workspace and admin page render so the frontend can hide the "+ New Dashboard" affordance and any "Fork as personal" affordance without an extra round-trip. The push MUST happen via `InitialStateBuilder::setAllowUserDashboards()` (REQ-INIT-002) — direct calls to `IInitialState::provideInitialState()` are forbidden by the `lint:initial-state` CI guard.

#### Scenario: Initial state matches setting on the workspace page
- GIVEN admin setting `allow_user_dashboards = '1'`
- WHEN any user loads the workspace page (`PageController::index`)
- THEN the page initial state MUST include `allowUserDashboards: true`
- AND the workspace `provide` MUST expose the same value to descendants

#### Scenario: Initial state matches setting on the admin page
- GIVEN admin setting `allow_user_dashboards = '0'`
- WHEN an admin loads the LaunchPad admin settings page (`LaunchPadAdmin::getForm`)
- THEN the admin initial state MUST include `allowUserDashboards: false`

#### Scenario: Frontend honours the flag
- GIVEN initial state has `allowUserDashboards: false`
- WHEN the workspace renders
- THEN the "Create dashboard…" entry in `DashboardConfigMenu` MUST NOT be visible
- AND the empty-state "Create dashboard" button in `Views.vue` MUST NOT be visible
- AND any "Fork as personal" affordance MUST NOT be visible
- AND attempting to invoke the underlying actions via direct API call MUST still hit the 403 (defense in depth — REQ-ASET-003)

#### Scenario: Toast surfaces the stable error code on direct API invocation
- GIVEN the frontend `useDashboardStore.createDashboard` is invoked
- AND the backend returns HTTP 403 with `error: 'personal_dashboards_disabled'`
- THEN the store MUST surface a localised toast via `@nextcloud/dialogs::showError` reading the `Personal dashboards are not enabled by your administrator` translation
- AND the original error MUST be re-thrown so callers can short-circuit

### Requirement: Program schemes and single sign-on launch templates are admin settings (REQ-ASET-020)

The admin settings MUST hold `tileAllowedSchemes` (stored as `tile_allowed_schemes`), a list of lower-case URL schemes a program tile may use, and `ssoLaunchTemplates` (stored as `sso_launch_templates`), a list of `{key, name, urlTemplate}` where `urlTemplate` is an https address containing `{appId}` exactly once. Both MUST be empty by default. A write MUST be refused with HTTP 400, naming the entry, when a scheme is not lower-case or is one of `javascript`, `data`, `file`, `vbscript`, `about` or `blob`, or when a template is not https, lacks or repeats `{appId}`, carries another placeholder or credentials, or reuses a key; a refused write MUST leave both lists as they were. A stored value that no longer validates MUST read as empty. With these two, `GET /api/admin/settings` (REQ-ASET-001) returns fourteen keys; the REQ-ASET-001 list is updated when this change is archived.

#### Scenario: A script scheme cannot be allowed

- **GIVEN** an administrator on the LaunchPad admin page
- **WHEN** they save `javascript` as an allowed scheme
- **THEN** the response is 400 naming `javascript` and the allowed list is unchanged

#### Scenario: A launch template must be https with the app id

- **GIVEN** an administrator defining a launch template
- **WHEN** they save `http://idp.example.nl/{appId}`
- **THEN** the response is 400 and no template is stored

### Requirement: One list of allowed websites with a purpose per site, behind a mode (REQ-ASET-021)

The Security tab (board `LpAdminSecurity`) SHALL hold one card "Allowed websites" ("Toegestane websites"). Its
first row SHALL be the mode `allowedSitesMode` (stored as `allowed_sites_mode`), a row of three radios: Allow all
("Alles toestaan"), Allow none ("Niets toestaan") and Only this list ("Alleen deze lijst"), each with the hint the
board draws. Under it, shown only when the mode is Only this list, SHALL be the list of hosts, each with its purpose:
Embed ("Insluiten"), Fetch ("Ophalen") or Embed and fetch, as a table with Remove, the add form (Website, Purpose,
Add website) and one Save that stores the mode and the list together. The list SHALL be stored as one admin setting
in every mode, so switching the mode loses no entry.

The mode SHALL decide what the purposes admit. Embed covers the embedded page widget and images from outside; Fetch
covers live tiles, health pings, external calendar and news feeds and the framability probe. In Only this list, each
feature SHALL check a URL against the hosts allowed for its purpose and SHALL stay fail-closed: a host not on the
list, or on it for the other purpose only, SHALL be refused. In Allow none, every URL SHALL be refused. In Allow all,
every `http(s)` URL with a host SHALL pass the list check; the server-side guard of REQ-ASET-022 SHALL still run on
every fetch. A host SHALL be saved lower case, without scheme, path or port, and an entry that is not a host SHALL
be refused with a message.

The default of `allowedSitesMode` SHALL be `all` for a new install. A repair step that runs on upgrade SHALL write
`list` when no mode is stored, so an install that exists before this change keeps its list and its behaviour, an
empty list included; the step SHALL never overwrite a stored mode. On the first upgrade after `allowed-websites-list`,
the hosts of the former per-feature allow-lists are merged into the list with the purpose they had, so nothing that
worked stops working. `GET /api/admin/settings` (REQ-ASET-001) SHALL return `allowedSitesMode` next to the list.

#### Scenario: A new install allows every website

- **GIVEN** Launchpad is installed for the first time
- **WHEN** Noor opens the Security tab
- **THEN** Allow all is selected and no table or add form is shown
- **AND** an author who places an embedded page from `https://app.powerbi.com/...` sees it render

@e2e exclude covered by StartAllowedSitesOnAllowAllTest::testNewInstallStartsOnAllowAll (phpunit; the install step stores Allow all), src/components/admin/__tests__/AllowedSitesSettings.spec.js 'shows the list only in list mode and saves the mode with the kept list' (vitest; Allow all checked, no table and no add form) and AllowedSitesModeTest::testEmbeddedPageFollowsTheMode (phpunit; under Allow all any public https host is allowed and validates as an embedded page)

#### Scenario: An upgraded install keeps its list

- **GIVEN** before the upgrade the allowed websites held `kcc-api.zuiddrecht.nl` with Fetch and `app.powerbi.com` with Embed
- **WHEN** the app is upgraded
- **THEN** Only this list is selected, the table lists both hosts with their purposes, and a live tile on
  `https://status.example.net/` is refused as before

@e2e exclude the install-only Allow all step is not run on an upgrade, so no browser can reach this state; covered by AllowedSitesModeTest::testAnUpgradedInstallKeepsItsList (phpunit)

#### Scenario: An upgraded install with an empty list admits nothing

- **GIVEN** before the upgrade the allowed websites were empty
- **WHEN** the app is upgraded
- **THEN** Only this list is selected with an empty table, and an embedded page on any host is refused

@e2e exclude the install-only Allow all step is not run on an upgrade, so no browser can reach this state; covered by AllowedSitesModeTest::testAnUpgradedInstallWithAnEmptyListAdmitsNothing (phpunit)

#### Scenario: Allow none closes everything

- **GIVEN** Noor selects Allow none and saves
- **WHEN** an author configures a live tile on `https://kcc-api.zuiddrecht.nl/wachttijd`
- **THEN** the tile is refused at save time and `GET /api/admin/settings` returns `allowedSitesMode` `none`

#### Scenario: Power BI may be embedded, not called

- **GIVEN** the mode is Only this list and the list holds `app.powerbi.com` with purpose Embed
- **WHEN** an author places an embedded page from `https://app.powerbi.com/...`
- **THEN** the widget saves and renders
- **AND** a live tile with a URL on `app.powerbi.com` is refused at save time

#### Scenario: The KCC API may be called, not embedded

- **GIVEN** the list holds `kcc-api.zuiddrecht.nl` with purpose Fetch
- **WHEN** an author configures a live tile on `https://kcc-api.zuiddrecht.nl/wachttijd`
- **THEN** the tile fetches its value
- **AND** an embedded page on that host is refused

#### Scenario: Existing per-feature lists survive the upgrade

- **GIVEN** before the upgrade `livetile_allowed_hosts` held `kcc-api.zuiddrecht.nl` and the embed list held `app.powerbi.com`, and the merge had not run
- **WHEN** the app is upgraded
- **THEN** the Allowed websites block lists `kcc-api.zuiddrecht.nl` with Fetch and `app.powerbi.com` with Embed

#### Scenario: The list survives a switch of mode

- **GIVEN** the list holds four hosts
- **WHEN** Noor switches to Allow all, saves, switches back to Only this list and saves
- **THEN** the table shows the same four hosts with their purposes

### Requirement: The administration shows the thirteen drawn tabs (REQ-ADM-032)

The administration page SHALL show the thirteen tabs the Beheer boards draw, in the order of the tab strip of board
`LpAdmin`: General, Announcements, Templates, Roles and permissions, Sharing, Security, Kiosk, Versions and analytics,
Controls, Demo data, Group dashboards, Detail fields, Profile fields. There SHALL be no Organisation menu tab: the menu
is the Menu widget (`menu-widget`). Search shortcuts SHALL be a card of General, Communities (pinned conversations) a
card of Group dashboards, and Embeds and App catalogue cards of Security (REQ-ADM-039). An address that names a former
tab (`/admin/embeds`, `/admin/search-shortcuts`, `/admin/communities`, `/admin/app-catalogue`, `/admin/org-navigation`,
`#embeds`, `#app-catalogue`, `#org-navigation`) SHALL open the tab that holds it, scrolled to that section, or General
for the organisation menu, keeping the embed form's pre-selection (`embedType`, `embedId`, `embedDashboard`). The check
that the reader is a (delegated) administrator SHALL come before that redirect.

#### Scenario: The tab strip as drawn

- **WHEN** an administrator opens the Launchpad administration
- **THEN** the tab strip shows thirteen tabs, General first, Security sixth after Sharing, and Profile fields last,
  without Organisation menu
- **AND** General holds the Search shortcuts card and no Allowed websites or Embeds card

#### Scenario: An old address opens its section

- **WHEN** an administrator opens `/apps/launchpad/admin/app-catalogue`
- **THEN** the address becomes `/settings/admin/launchpad#app-catalogue`, the Security tab is selected and the App
  catalogue card is in view

#### Scenario: A link into the embeds keeps its pre-selection

- **WHEN** an administrator follows a dashboard's "Embed" link to `/apps/launchpad/admin/embeds?embedType=dashboard&embedId=<uuid>`
- **THEN** Security opens on the Embed tokens card with the create form for that dashboard

#### Scenario: The old organisation menu address

- **WHEN** an administrator opens `/settings/admin/launchpad#org-navigation`
- **THEN** the General tab is open and the page says where the menu went: "The organisation menu is now the Menu
  widget on the dashboard <name>" (nl "Het organisatiemenu is nu de widget Menu op het dashboard <naam>") with a
  link to that dashboard

### Requirement: The admin page lives in Nextcloud's settings framework (REQ-ADM-036)

Launchpad's admin page SHALL be `/settings/admin/launchpad`, registered through `lib/Settings/` (an admin settings
class in Launchpad's admin section) and rendered by a settings entry point, inside Nextcloud's settings shell with
Nextcloud's admin menu on the left and Launchpad selected (boards LpAdmin and LpAdmin*; ADR-004, ADR-079). It SHALL
use nextcloud-vue's admin settings template: on the first tab the version card first (version, Nextcloud, support,
Restart setup, Tour, Documentation), then one settings section per feature. It SHALL NOT show Launchpad's header or More
menu, and SHALL NOT show the buildiq button (REQ-ADM-038).

Every tab SHALL be a tab of this page, in the order of REQ-ADM-032. The former tabs no board draws SHALL be cards of
drawn tabs: Search shortcuts of General, Communities of Group dashboards, Embeds and App catalogue of Security; their
old fragments and old routes SHALL open the tab that holds them at that card. The open tab SHALL be in the URL
fragment (`/settings/admin/launchpad#templates`), named after the tab (`#general`, `#announcements`, `#templates`,
`#roles-permissions`, `#sharing`, `#security`, `#kiosk`, `#versions-analytics`, `#controls`, `#demo-data`,
`#group-dashboards`, `#detail-fields`, `#profile-fields`; `#versioning-audit` and `#operations` keep working), so a
link opens that tab and the back button returns to the previous one. A tab SHALL load its content when first opened,
inside its own `tabpanel`.

#### Scenario: An administrator opens the page

- **GIVEN** Noor is a Nextcloud administrator
- **WHEN** she opens `/settings/admin/launchpad`
- **THEN** Nextcloud's admin menu is on the left with Launchpad selected, the General tab is open with the version card
  first, and no Launchpad header, More menu or buildiq button is shown

#### Scenario: A tab by its link

- **WHEN** Noor opens `/settings/admin/launchpad#sharing`
- **THEN** the Sharing tab is open and its content is inside the Sharing `tabpanel`

#### Scenario: The Security tab by its link

- **WHEN** Noor opens `/settings/admin/launchpad#security`
- **THEN** the Security tab is open and its content is inside the Security `tabpanel`

#### Scenario: A folded tab opens its section

- **WHEN** Noor opens `/settings/admin/launchpad#embeds`
- **THEN** the Security tab is open at its Embed tokens card, and the tab strip has no Embeds tab

### Requirement: The old admin route redirects (REQ-ADM-033)

`/apps/launchpad/admin` and `/apps/launchpad/admin/<tab>` SHALL answer with a redirect (303) to
`/settings/admin/launchpad#<tab>`, General when no tab or an unknown tab is named. They SHALL NOT render a page of
their own.

#### Scenario: An old bookmark

- **GIVEN** Noor bookmarked `/apps/launchpad/admin/sharing`
- **WHEN** she opens it
- **THEN** she lands on `/settings/admin/launchpad#sharing` with the Sharing tab open

### Requirement: Delegated admin settings per area (REQ-ADM-034)

Launchpad SHALL register two delegable admin settings classes in its section: one for the whole page and one for the
Announcements tab only. A Nextcloud administrator holds both. A person to whom Nextcloud's admin delegation gives only
the announcements class SHALL see the Launchpad entry in the admin settings with only the Announcements tab and no
version card. The server SHALL authorize every admin endpoint with the class it belongs to
(`#[AuthorizedAdminSetting]`) before the operation runs, regardless of what the page shows.

#### Scenario: An announcements manager who is not an administrator

- **GIVEN** Femke is in the group to which an administrator delegated the Launchpad announcements setting, and is not an
  administrator
- **WHEN** she opens `/settings/admin/launchpad`
- **THEN** she sees only the Announcements tab
- **AND** `PUT /api/admin/settings` answers 403 for her

### Requirement: No admin page in the app's router or manifest (REQ-ADM-035)

The app's vue-router SHALL NOT hold an admin settings component, and `src/manifest.json` SHALL NOT declare an admin page,
so an admin page can never be reached as an app route or customised as a manifest page (ADR-004, hydra gate
admin-router).

#### Scenario: The manifest has no admin page

- **GIVEN** the built app
- **WHEN** the manifest's pages and the router's routes are read
- **THEN** none of them is an admin settings page
@e2e exclude a static property of the manifest and the router; pinned by the manifest check and the hydra admin-router gate

### Requirement: Order of groups names the dashboard each group gets (REQ-ASET-025)

Each row of the Order of groups card (board `LpAdminSharing`) SHALL show, under the position and the group's name, the
name of the dashboard that group gets: the group's default group dashboard, else its oldest group dashboard. A group
without a group dashboard SHALL show no second line. `GET /api/admin/groups` SHALL return these names as `dashboards`,
an object of dashboard name per group id, beside `active`, `inactive` and `allKnown`.

#### Scenario: A group shows its dashboard

- GIVEN group `kcc` has the default group dashboard "KCC-wachtrij" and an older one "Oud"
- WHEN an administrator opens the Sharing tab
- THEN the row "1 · KCC" shows "KCC-wachtrij" under it
- AND `GET /api/admin/groups` returns `dashboards.kcc = "KCC-wachtrij"`

#### Scenario: A group without a dashboard

- GIVEN group `eng` has no group dashboard
- WHEN the Order of groups card renders
- THEN the row for `eng` has no dashboard line

### Requirement: The Health card shows four figures (REQ-ASET-026)

`GET /api/admin/health`, for LaunchPad administrators only, SHALL return `checkedAt` (unix time of the check),
`database` (whether a trivial query answers), `lastCron` (the last background job run, or null), `feeds` (`total` news
feeds Launchpad refreshes and how many are `failing`, those whose last fetch failed) and `storageBytes` (the size of the
files in Launchpad's app data). The Controls tab's Health card SHALL show them as REQ-PROM-011 describes.

#### Scenario: The figures of a running instance

- GIVEN the database answers, cron last ran at 10:40, one of six feeds failed and the widget files take 412 MB
- WHEN an administrator opens the Controls tab
- THEN the Health card shows Database "in order", Background jobs "last run 10:40", News feeds "1 of 6 does not
  answer" and Widget file storage "412.0 MB"

#### Scenario: Only administrators read the figures

- WHEN a user who is not a LaunchPad administrator requests `GET /api/admin/health`
- THEN the response is 403

### Requirement: Imports take a dropped file (REQ-ASET-027)

The import parts of the Export and import card and of the Import from Confluence card (board `LpAdminMaintenance`)
SHALL each be a drop zone: an upload icon, one line that says what to drop, and a Choose file button. A file dropped
on the zone or chosen with the button SHALL be the file the import runs on, and its name SHALL show under the line.

#### Scenario: Drop an export file

- WHEN an administrator drops `export.zip` on the Export and import drop zone
- THEN `export.zip` shows under the line and Upload archive imports it

### Requirement: Add forms on Security put two fields side by side (REQ-ASET-028)

On the Security tab (board `LpAdminSecurity`) the add forms of Allowed websites (Website and Purpose), Services to
discover (Name and Web address) and Sign-on templates (Name and Key, the sign-on address below them) SHALL put their
fields side by side in one row that wraps on a narrow screen, with the add button on its own row under the fields.

#### Scenario: Two fields in one row

- WHEN an administrator opens the Security tab on a wide screen
- THEN Name and Web address of Services to discover sit next to each other with Add service under them

### Requirement: Embed tokens and App catalogue are tables (REQ-ASET-029)

On the Security tab the approved apps of the App catalogue SHALL be a table with the columns App, Address and Visible
to and Edit and Remove per row, followed by Add app; the open requests SHALL be a table with Asked by, App and Note and
Approve and Decline per row. The embed tokens SHALL be a table with Name, Shows, Website, Expires and Status, with Edit
and Revoke on an active token and Restore on a revoked one, followed by New embed token. The token's name opens its
details.

#### Scenario: The token table as drawn

- GIVEN an active token "Website Zuiddrecht" for `https://www.zuiddrecht.nl` without an expiry and a revoked token
- WHEN an administrator opens the Security tab
- THEN the first row reads "Website Zuiddrecht", what it shows, "www.zuiddrecht.nl", "Never", "Active" with Edit and
  Revoke
- AND the revoked row offers Restore

### Requirement: Views per dashboard picks its period with radios (REQ-ASET-030)

The Views per dashboard card (board `LpAdminAnalytics`) SHALL offer the period as a group of radios labelled Period: 7
days, 30 days (chosen at first) and 90 days. Choosing one SHALL reload the views and the tile clicks for that period.

#### Scenario: Choose 7 days

- WHEN an administrator chooses 7 days
- THEN the views and the tile clicks show the last 7 days

## Non-Functional Requirements

- **Performance**: GET /api/admin/settings MUST return within 100ms. Settings lookups during user operations (e.g., `PermissionService::canCreateDashboard()`) query the `AdminSettingMapper` each time; caching is NOT currently implemented.
- **Security**: All admin settings endpoints MUST require Nextcloud admin authentication. Settings MUST NOT be exposed to non-admin users in any way (not even setting keys).
- **Data integrity**: Settings MUST survive server restarts and app updates. Missing settings MUST fall back to documented defaults without errors.
- **Accessibility**: The admin settings form MUST have proper labels, be keyboard-navigable, and meet WCAG AA standards. Toggle states MUST be communicated to screen readers.
- **Localization**: All setting labels, descriptions, validation messages, and success/error notifications MUST support English and Dutch.

### Current Implementation Status

**Fully implemented:**
- REQ-ASET-001 (Retrieve Admin Settings): `AdminSettingsService::getSettings()` in `lib/Service/AdminSettingsService.php` returns all 4 settings with documented defaults. `AdminController::getSettings()` in `lib/Controller/AdminController.php` exposes GET /api/admin/settings. Non-admin access is blocked because AdminController lacks `#[NoAdminRequired]`.
- REQ-ASET-002 (Update Admin Settings): `AdminSettingsService::updateSettings()` accepts abbreviated camelCase params (`defaultPermLevel`, `allowUserDash`, `allowMultiDash`, `defaultGridCols`). `AdminController::updateSettings()` returns `{"status": "ok"}`.
- REQ-ASET-003 (Allow User Dashboards — runtime gating): `DashboardService::getAllowUserDashboards()` and `DashboardService::assertPersonalDashboardsAllowed()` in `lib/Service/DashboardService.php` are the canonical reader and gate. `DashboardApiController::create()` calls the assert FIRST and returns the stable `{status:'error', error:'personal_dashboards_disabled', message:...}` envelope mapped from `PersonalDashboardsDisabledException` (`lib/Exception/PersonalDashboardsDisabledException.php`). The defense-in-depth `PermissionService::canCreateDashboard()` and `AdminSettingsService::getSettings()` defaults also return `false` so a missing row blocks creation everywhere.
- REQ-ASET-015 (Initial-state mirror): `PageController::index` and `LaunchPadAdmin::getForm` both call `DashboardService::getAllowUserDashboards()` and push the value via `InitialStateBuilder::setAllowUserDashboards()`. The frontend reads it via `loadInitialState('workspace' | 'admin')` and provides it down the tree (REQ-INIT-004); `DashboardConfigMenu`, `Views.vue`, and `AdminSettings.vue` inject it. `useDashboardStore.createDashboard` surfaces the 403 envelope as a localised toast via `@nextcloud/dialogs::showError`.
- REQ-ASET-004 (Allow Multiple Dashboards): `PermissionService::canHaveMultipleDashboards()` checks the setting. `DashboardApiController::checkCreatePermissions()` counts existing dashboards and returns 403 if multiples are disallowed.
- REQ-ASET-005 (Default Permission Level): `DashboardFactory::create()` in `lib/Service/DashboardFactory.php` hardcodes `PERMISSION_FULL` for user-created dashboards. The admin default setting is used as fallback by `PermissionService::getEffectivePermissionLevel()`.
- REQ-ASET-007 (Settings Persistence): Settings are stored in `oc_launchpad_admin_settings` table via `AdminSettingMapper`. Defaults are returned in-code when DB rows are absent.
- REQ-ASET-008 (Admin Settings UI): `LaunchPadAdmin` in `lib/Settings/LaunchPadAdmin.php` implements `ISettings`, `LaunchPadAdminSection` in `lib/Settings/LaunchPadAdminSection.php` implements `IIconSection`. Frontend in `src/components/admin/AdminSettings.vue` renders toggles, dropdowns, and save logic.
- REQ-ASET-012 (Group order setting): `AdminSettingsService::getGroupOrder()` and `setGroupOrder()` in `lib/Service/AdminSettingsService.php` read/write the `group_order` row via `AdminSettingMapper`. Defensive read returns `[]` on missing or corrupt JSON. `AdminSetting::KEY_GROUP_ORDER` is the canonical constant.
- REQ-ASET-013 (List groups for admin UI): `AdminSettingsController::listGroups()` in `lib/Controller/AdminSettingsController.php` exposes `GET /api/admin/groups` and assembles the disjoint `{active, inactive, allKnown}` split from `IGroupManager::search('')` and `getGroupOrder()`. Stale (unknown) IDs surface in `active` only.
- REQ-ASET-014 (Admin guard and payload validation): `AdminSettingsController::assertAdmin()` calls `IGroupManager::isAdmin($userSession->getUser()->getUID())` on both endpoints; `updateGroupOrder()` rejects missing or non-array `groups` keys with HTTP 400 and lets `setGroupOrder` enforce non-empty-string entries (HTTP 400 on `InvalidArgumentException`). Unknown group IDs are tolerated.

**Not yet implemented:**
- REQ-ASET-002 validation: No server-side validation for permission level values (any string accepted), grid column range (any integer accepted), or boolean type coercion. Documented as NOTEs in the spec.
- REQ-ASET-003 fork endpoint: The `POST /api/dashboards/{uuid}/fork` route is owned by the separate `fork-current-as-personal` capability and does not yet exist; gating will be added there with the same `PersonalDashboardsDisabledException` envelope.
- REQ-ASET-008 localization: UI labels use `t('launchpad', ...)` translation function but actual Dutch translations are not verified in l10n files.

### Standards & References
- Nextcloud Admin Settings API: `OCP\Settings\ISettings`, `OCP\Settings\IIconSection`
- Nextcloud AppConfig pattern (though this app uses a custom DB table instead of `IAppConfig`)
- WCAG 2.1 AA for the admin settings form (keyboard navigation, labels, focus indicators)
- WAI-ARIA: Toggle states for checkbox switches communicated via `NcCheckboxRadioSwitch`

### Requirement: Every admin tab is drawn in one pattern (REQ-ADM-037)

Every tab of the Launchpad administration SHALL be built the way its board draws it (`LpAdminGeneral`,
`LpAnnouncements`, `LpAdminTemplates`, `LpAdminRoles`, `LpAdminSharing`, `LpAdminSecurity`, `LpAdminKiosk`,
`LpAdminAnalytics`, `LpAdminMaintenance`, `LpAdminDemoData`, `LpAdminGroupDashboards`, `LpAdminDetailFields`,
`LpAdminProfileFields`; review 29 Nov 2026, items 53, 59 and 66):

- A tab is a single column of settings cards (`CnSettingsSection`), at most 1240 px wide. A card has an h2 title, an
  optional one-line description in the muted colour, an optional documentation link after the title, its rows with
  16 px between them, and, when it holds settings, one primary button "Save" (nl "Opslaan") at the right of its foot
  that stores that card's settings and nothing else (REQ-ASET-008). A card that is a list with row actions has no
  Save; a row action stores at once and a destructive one asks first.
- A list is a table with a header row; the last column holds the row's actions as small secondary buttons, a
  destructive one in the error colour. A status is one pill. A list that can hold more than twenty rows (groups,
  group dashboards, templates, embed tokens) has a filter field above it.
- A select is `NcSelect` with `inputLabel`; a boolean that changes behaviour is a switch (`NcCheckboxRadioSwitch
  type="switch"`) with its hint under the label; a choice of two to four kinds is a row of radio cards; hints sit
  under the field they explain.
- Dashboards, groups and people are shown by name, never by uuid or id; dates in the reader's locale, never as ISO
  strings.
- Editing one item of a list opens the dialog shell (nextcloud-vue `CnDialog`: kicker, title at the left, close in
  line, footer Cancel and the primary action; decision 29 Nov 2026), never a form in the page. Adding an item uses the
  form the board draws in the card, or the same dialog empty.
- Headings follow the pattern on every tab: h1 is the page, h2 a card, h3 a sub-heading inside a card
  (`LpAdminDetailFields` "Nieuw detailveld"). No tab uses h3 or h4 for a card.

#### Scenario: Sharing looks like General

- **GIVEN** Noor opens `/settings/admin/launchpad#sharing`
- **THEN** the tab shows the cards "Who may share, and with whom", "Order of groups" and "Dashboard register" of board
  `LpAdminSharing`, each a white card with an h2 and the same padding and spacing as the General cards
- **AND** "Who may share, and with whom" ends in one Save at the right and stores only when it is pressed
- **AND** "Order of groups" is one numbered list with Up on every row but the first and one Save; the inactive groups
  follow at the end of that list under a thin divider labelled Inactive, not in a second column (decision 29 Nov)

#### Scenario: Group dashboards is a filtered table of names

- **GIVEN** 74 Nextcloud groups exist
- **WHEN** Noor opens the Group dashboards tab and types "KCC" in the filter
- **THEN** the table shows the KCC row with the group's display name, the names of its group dashboards and the
  actions View and Manage, and no group id anywhere on the tab

#### Scenario: Profile fields and Detail fields read alike

- **WHEN** Noor opens Profile fields and then Detail fields
- **THEN** each tab is one card with the fields as a table (Label, Key, Type, the field's options, Edit and Remove) and
  under it the sub-heading "New profile field" or "New detail field" with the add form ending in "Add field"
- **AND** Edit on a row opens the same form in the dialog shell with the row's values filled in

#### Scenario: Demo data is a table, not a grid of pictures

- **WHEN** Noor opens Demo data
- **THEN** the showcases are rows of one table with name, language, what is in it, a status pill and Install or
  View and Remove, as `LpAdminDemoData` draws

#### Scenario: Controls keeps its blocks as cards

- **WHEN** Noor opens Controls
- **THEN** Health, Prometheus metrics, Export and import, Bulk actions, Import from Confluence, Legacy Nextcloud
  widgets and Clean up are each a card with an h2, and the boolean "Enable the legacy widget bridge" is a switch in a
  card that ends in Save
- **AND** no Embed usage, External image hosts or App catalogue card is on the tab

### Requirement: No buildiq button on an admin settings page (REQ-ADM-038)

An admin settings page (`/settings/admin/<app>`) SHALL NOT show the buildiq button or any "Edit in buildiq" link, for
Launchpad and for every Conduction app that renders its admin settings with nextcloud-vue's admin page head (review
29 Nov 2026, item 58). The head's edit control SHALL be off for admin settings; an app's own pages keep whatever the
app's manifest says (launchpad opts out everywhere, REQ-SHELL of `no-buildiq-edit-control`).

#### Scenario: No orange button on the admin page

- **GIVEN** buildiq is installed and Noor is an administrator
- **WHEN** she opens `/settings/admin/launchpad` on any tab
- **THEN** the page head shows Documentation and no buildiq button, and no element links to `?cn_edit=1`

#### Scenario: Another app's admin page

@e2e exclude another app's page: dossiq's admin settings and the page head they use belong to dossiq and nextcloud-vue, not to launchpad code. Launchpad's own opt-out of the buildiq control is pinned by src/__tests__/manifestNoBuildiqEdit.spec.js (vitest).

- **GIVEN** dossiq renders its admin settings with the same head and its pages show the buildiq control
- **WHEN** Noor opens `/settings/admin/dossiq`
- **THEN** no buildiq button is shown there, while dossiq's own pages keep it

### Requirement: The Security tab clusters what reaches outside (REQ-ADM-039)

The Security tab ("Beveiliging", `#security`) SHALL hold, in the order of board `LpAdminSecurity`, the cards:
Allowed websites (REQ-ASET-021), Services to discover (REQ-TILE-044), App catalogue (REQ-ACAT-001 and REQ-ACAT-004,
the approved apps and the open requests), Program and sign-on tiles (REQ-ASET-020), Embed tokens (the admin embed
token list and New embed token, opening the existing dialog), Embed usage (the telemetry switch of REQ-EMB-008) and
Office networks (`officeNetworks`). These cards SHALL NOT be on General or Controls any more. External image hosts
SHALL NOT be a card anywhere: images follow Allowed websites (REQ-IMG-006). Every card SHALL follow REQ-ADM-037; a
list card stores on its row actions, a settings card on its own Save. Sharing keeps public links and the public start
page; Controls keeps Prometheus metrics.

#### Scenario: Everything that reaches outside is on one tab

- **WHEN** Noor opens `/settings/admin/launchpad#security`
- **THEN** the cards Allowed websites, Services to discover, App catalogue, Program and sign-on tiles, Embed tokens,
  Embed usage and Office networks are shown in that order, each a white card with an h2

#### Scenario: General and Controls are lighter

- **WHEN** Noor opens `#general` and then `#controls`
- **THEN** General shows Default settings, Launchpad as default app, Custom CSS, Group-shared dashboards and Search
  shortcuts and no card that moved, and Controls shows no Embed usage, External image hosts or App catalogue card

#### Scenario: A delegated announcements manager does not see it

- **GIVEN** Femke holds only the Launchpad announcements setting (REQ-ADM-034)
- **WHEN** she opens `/settings/admin/launchpad`
- **THEN** she sees only the Announcements tab, and `PUT /api/admin/settings` with `allowedSitesMode` answers 403

### Requirement: The server never fetches private, loopback or link-local addresses (REQ-ASET-022)

Every server-side request Launchpad makes to an address an author or administrator entered (live tiles, health pings,
external calendar and news feeds, the framability probe of the embedded page widget, services to discover) SHALL pass
one egress guard before the connection opens, in every mode of REQ-ASET-021. The guard SHALL resolve every address
(A and AAAA) of the host and SHALL refuse the request when any of them is private (RFC 1918, `fc00::/7`), loopback
(`127.0.0.0/8`, `::1`), link-local (`169.254.0.0/16`, `fe80::/10`), a cloud metadata address (`169.254.169.254`,
`fd00:ec2::254`), unspecified, multicast or reserved, or when the host is an IP literal in one of those ranges. The
guard SHALL connect to an address it checked, so a second lookup cannot answer differently (DNS rebinding); where the
HTTP client cannot pin the address, the guard SHALL resolve again after the response and discard it when the answers
differ. The client SHALL follow no redirect on its own; each hop SHALL pass the guard again, five hops at most. A
refused request SHALL be logged at info level with the host and the reason, without the full URL's query string, and
answered to the widget with the reason `blocked-private` (REQ-ASET-023). A deployment that must reach an intranet
address in Only this list mode SHALL set `allowed_sites_reach_private` through `occ config:app:set`; there is no
setting for it in the page, and it never applies in Allow all mode. The addresses an administrator entered under
Services to discover (REQ-TILE-044) are exempt from the address ranges: the administrator named them, so services on
the server itself (`http://localhost:3000`) stay reachable there. The exemption covers exactly the listed addresses,
fetched without redirects; every other server-side request stays guarded.

#### Scenario: Allow all does not reach the metadata service

- **GIVEN** the mode is Allow all
- **WHEN** an author configures a live tile on `http://169.254.169.254/latest/meta-data/`
- **THEN** the request is refused before a connection opens and the tile shows the blocked-private message

@e2e exclude covered by EgressGuardTest::testTheGuardedGetRefusesBeforeConnecting (phpunit), which asserts the metadata address is refused as blocked-private with the client never called

#### Scenario: A public name that resolves privately

- **GIVEN** the mode is Allow all and `inside.example.net` resolves to `203.0.113.10` and `10.0.0.5`
- **WHEN** a health ping on `https://inside.example.net/health` runs
- **THEN** it is refused, because one of the resolved addresses is private

@e2e exclude covered by EgressGuardTest::testRefusesANameWithOnePrivateAddress (phpunit), with this scenario's host and addresses

#### Scenario: A redirect to a private address

- **GIVEN** the mode is Allow all and `https://feeds.example.net/ics` answers 302 to `http://127.0.0.1:8080/`
- **WHEN** the calendar widget fetches the feed
- **THEN** the redirect is not followed and the widget shows the blocked-private message

@e2e exclude covered by CalendarWidgetServiceTest::testARedirectToAPrivateAddressIsRefusedAsBlockedPrivate (phpunit), which asserts the 302 to 127.0.0.1:8080 is requested once, never cached, and answered to the widget as blocked-private

#### Scenario: Services to discover reach the server itself

- **GIVEN** the mode is Allow all and Services to discover lists Grafana at `http://localhost:3000`
- **WHEN** the Add tiles dialog asks which services answer
- **THEN** launchpad asks `http://localhost:3000`, and a live tile on the same address is still refused with blocked-private
@e2e exclude covered by FoundServicesServiceTest::testAServiceThatAnswersIsFound (the listed Grafana at http://localhost:3000 is asked) and EgressGuardTest::testRefusesLocalhostByName (a live tile on localhost answers blocked-private) (phpunit)

#### Scenario: A listed intranet host needs the escape hatch

- **GIVEN** the mode is Only this list, `kcc-api.intern` is on the list with Fetch and resolves to `10.20.4.8`
- **WHEN** a live tile on `https://kcc-api.intern/wachttijd` runs without `allowed_sites_reach_private`
- **THEN** it is refused with blocked-private
- **AND** with `allowed_sites_reach_private` set to `yes` the same tile fetches its value

@e2e exclude covered by EgressGuardTest::testTheEscapeHatch and EgressGuardTest::testRefusesPrivateAddresses (phpunit): 10.20.4.8 passes only with reachPrivate, and allowed_sites_reach_private=yes counts only under Only this list

### Requirement: A widget pointing at a blocked site says why (REQ-ASET-023)

When a widget's URL is refused by the mode, the list or the guard, the widget SHALL render, in place of its content,
one of three sentences in the reader's language, with the host, and a second line "An administrator changes this
under Security" (nl "Een beheerder past dit aan onder Beveiliging"): for `blocked-none` "Your organisation allows no
websites in widgets" (nl "Je organisatie staat geen websites toe in widgets"); for `blocked-list` "<host> is not on
the list of allowed websites for <purpose>" (nl "<host> staat niet op de lijst met toegestane websites voor
<doel>"); for `blocked-private` "<host> is a private or local address, which Launchpad never fetches" (nl "<host>
is een privé- of lokaal adres, dat Launchpad nooit ophaalt"). The sentence SHALL be shown at save time in the widget
form and at render time on the dashboard, SHALL carry an icon and text (never colour alone), and SHALL be the same
text in every widget that fetches or embeds: embedded page, image, live tile, health ping, calendar and news feeds.
The reason SHALL travel in the error payload of the refusing endpoint as `reason` with one of the three values.

#### Scenario: A blocked embed on the dashboard

- **GIVEN** the mode is Only this list and `status.example.net` is not on it
- **WHEN** Pieter opens a dashboard with an embedded page on `https://status.example.net/board`
- **THEN** the widget shows "status.example.net is not on the list of allowed websites for embedding" and the line
  about Security, and no frame is loaded

#### Scenario: The form says it before saving

- **GIVEN** the mode is Allow none
- **WHEN** an author enters `https://app.powerbi.com/view` in the embedded page form
- **THEN** the form shows "Your organisation allows no websites in widgets" and Save is refused with `reason`
  `blocked-none`

### Requirement: The admin page carries its first reads (REQ-ADM-040)

The admin settings page SHALL carry, in its initial state, the answers of the reads it makes as it mounts: the admin
settings, the setup wizard's state, the footer settings, where the former organisation menu went, the dashboards of
every group the page lists and the admin tour's completed and paused preferences. Each SHALL be the answer the endpoint
gives the viewer, with its status, made through the same controller action. The settings, the wizard state and the
footer settings SHALL be carried only for a viewer who holds the Launchpad admin setting. A read the
endpoint refuses or that fails SHALL be left out, so the page asks for it. The page SHALL answer the first matching
request of each from what it carries, once; every later request SHALL ask the server.

#### Scenario: An administrator opens the admin page

- **GIVEN** Noor is an administrator
- **WHEN** she opens `/settings/admin/launchpad`
- **THEN** the page sends none of `GET /api/admin/settings`, `GET /api/admin/setup-wizard/state`,
  `GET /api/admin/footer-settings`, `GET /api/admin/org-navigation`, `GET /api/dashboards/group/default` and the two
  `GET /api/preferences/admin-walkthrough-*` requests, and shows the settings it carries

#### Scenario: A delegate without the admin setting

@e2e exclude the suite has no delegated-admin account; which reads a viewer without the admin setting carries is asserted by AdminApiReadsTest::testWithoutTheAdminSettingTheSettingsAndWizardStayOut

- **GIVEN** Pieter may manage announcements only
- **WHEN** he opens the admin page
- **THEN** the page carries neither the settings, the wizard state nor the footer settings, and asking for them is
  refused as before
