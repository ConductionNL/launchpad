---
status: done
retrofit_extensions:
  - REQ-DASH-038
  - REQ-DASH-039
  - REQ-DASH-040
  - REQ-DASH-041
---

# Dashboards Specification

## Purpose

Dashboards are the core organizational unit in LaunchPad. Each user can create and manage multiple personal dashboards, each acting as a container for widget placements, tiles, and layout configuration. Dashboards define the grid structure, permission level, and active state. Only one dashboard can be active per user at a time, serving as their landing page when they open Nextcloud. Dashboards can also be of type `admin_template`, managed by administrators for distribution to users.

## Data Model

Each dashboard record is stored in the `oc_launchpad_dashboards` table with the following fields:
- **id**: Auto-increment integer primary key
- **uuid**: Unique identifier (UUID v4)
- **userId**: Nextcloud user ID of the dashboard owner
- **name**: Human-readable dashboard name
- **description**: Optional description of the dashboard purpose
- **type**: Either `user` (personal) or `admin_template` (admin-managed template)
- **basedOnTemplate**: Nullable integer foreign key to the source admin template dashboard ID (set when a user copy is created from a template)
- **gridColumns**: Number of grid columns (default: 12)
- **permissionLevel**: One of `view_only`, `add_only`, `full` (inherited from template or set by admin)
- **targetGroups**: JSON string of group IDs (used for admin templates)
- **isDefault**: SMALLINT (0/1) flag for admin templates indicating default distribution
- **isActive**: SMALLINT (0/1) flag indicating if this is the user's currently active dashboard
- **createdAt**: Timestamp string (Y-m-d H:i:s)
- **updatedAt**: Timestamp string (Y-m-d H:i:s)

## Requirements

### Requirement: Create Personal Dashboard (REQ-DASH-001)

Users MUST be able to create new personal dashboards with a name, optional description, and default grid configuration.

#### Scenario: Create a dashboard with default settings
- GIVEN a logged-in Nextcloud user "alice"
- WHEN she sends POST /api/dashboard with body `{"name": "My Work Dashboard"}`
- THEN the system MUST create a new dashboard with:
  - A generated UUID v4 (via custom `DashboardFactory::generateUuid()`)
  - `userId` set to "alice"
  - `type` set to "user"
  - `isActive` set to 1 (true) -- the newly created dashboard becomes active, and all other user dashboards are deactivated via `deactivateAllForUser()`
  - `gridColumns` set to 12 (hardcoded in `DashboardFactory::create()`)
  - `permissionLevel` set to "full" (hardcoded as `Dashboard::PERMISSION_FULL`)
- AND the response MUST return HTTP 201 with the full dashboard object including the generated id and uuid

#### Scenario: Create a dashboard with custom settings
- GIVEN a logged-in Nextcloud user "bob"
- WHEN he sends POST /api/dashboard with body `{"name": "Analytics", "description": "Data overview"}`
- THEN the system MUST create the dashboard with the specified name and description
- AND `gridColumns` MUST be set to 12 (custom gridColumns is not exposed in the create endpoint)

#### Scenario: Create a dashboard with invalid grid columns
- GIVEN a logged-in Nextcloud user "alice"
- WHEN she sends POST /api/dashboard with body `{"name": "Test", "grid_columns": 0}`
- THEN the system MUST return HTTP 400 with a validation error
- AND `gridColumns` MUST only accept positive integers (minimum 1, maximum 24)
- NOTE: Grid column validation is NOT currently implemented
@e2e exclude never built: the create path validates no column count, DashboardApiController::create() reads only `gridColumns` and offeredGridColumns() turns any count outside 6, 8 and 12 into null, the administrator's default, with 201 (the snake_case `grid_columns` is not read at all); the only refusal of a column count is the update path's 6/8/12 rule of REQ-DASH-038, not the 1..24 range this scenario names

#### Scenario: Create a dashboard without a name
- GIVEN a logged-in Nextcloud user "alice"
- WHEN she sends POST /api/dashboard with body `{}`
- THEN the system MUST create a dashboard with the default name "My Dashboard"
- NOTE: The controller defaults name to "My Dashboard" if null. No validation error is returned.

#### Scenario: Dashboard creation creates default placements
- GIVEN user "alice" has no dashboards and no templates apply
- AND her groups carry a role layout (REQ-RFP-002) that seeds nothing
- WHEN she accesses LaunchPad for the first time (triggers `tryCreateFromTemplate()`)
- THEN the system MUST create a "My Dashboard" with two default placements:
  - "recommendations" widget at (0, 0) with size 6x5
  - "activity" widget at (6, 0) with size 6x5
- AND both placements MUST have `showTitle: 1`, `isVisible: 1`, and appropriate sortOrder values
@e2e exclude GIVEN unreachable on the CI instance: SeedDefaultDashboard seeds a `default`-group dashboard that every new user resolves to before tryCreateFromTemplate() runs, and removing it would empty the shared instance; the product also seeds the tile and Files bundle now, not recommendations/activity (the scenario text is stale). Pinned by tests/Unit/Service/DashboardServiceCreateDefaultsTest.php::testSeedDefaultsInsertsThreeTilesAndFilesWidget and tests/Unit/Service/DashboardServiceCreationGoldenTest.php::testProvisionedDashboardPlacements

### Requirement: List User Dashboards (REQ-DASH-002)

Users MUST be able to retrieve a list of all their dashboards, scoped to their user ID.

#### Scenario: List dashboards for a user with multiple dashboards
- GIVEN user "alice" has 3 dashboards: "Work" (active), "Personal", "Analytics"
- WHEN she sends GET /api/dashboards
- THEN the system MUST return HTTP 200 with an array containing all 3 dashboards
- AND each dashboard object MUST include: id, uuid, name, description, type, basedOnTemplate, gridColumns, permissionLevel, targetGroups, isDefault, isActive, createdAt, updatedAt
- AND the active dashboard MUST have `isActive: 1`

#### Scenario: List dashboards for a user with no dashboards
- GIVEN user "bob" has never created a dashboard and no template has been distributed to him
- WHEN he sends GET /api/dashboards
- THEN the system MUST return HTTP 200 with an empty array

#### Scenario: Dashboards are user-scoped
- GIVEN user "alice" has 3 dashboards and user "bob" has 1 dashboard
- WHEN "alice" sends GET /api/dashboards
- THEN the response MUST contain only alice's 3 dashboards
- AND bob's dashboard MUST NOT be included
- AND admin templates (type: "admin_template") MUST NOT be included

### Requirement: Get Active Dashboard (REQ-DASH-003)

Users MUST be able to retrieve their currently active dashboard along with its placements and effective permission level in a single request.

#### Scenario: Get the active dashboard
- GIVEN user "alice" has dashboard "Work" and chose Set as default on it (her start dashboard, REQ-DASH-018 step 1)
- WHEN she sends GET /api/dashboard
- THEN the system MUST return HTTP 200 with an object containing:
  - `dashboard`: the "Work" dashboard object, resolved by the REQ-DASH-018 chain in the same order as the page shell
  - `placements`: array of all widget placements on this dashboard
  - `permissionLevel`: the effective permission level string (resolved via `PermissionService::getEffectivePermissionLevel()`)

#### Scenario: No active dashboard exists but user has dashboards
- GIVEN user "bob" has 2 personal dashboards, none marked as active, and no start dashboard of his own
- AND the `default` group's default is the start page Vandaag
- WHEN he sends GET /api/dashboard
- THEN the system MUST return the start page (REQ-DASH-018 step 3), not one of his own dashboards (step 6)
- AND it MUST NOT activate any of his dashboards; the last-used dashboard never decides (REQ-DASH-019)
- NOTE: until 28 Nov 2026 (#2522) this read returned the active dashboard first and otherwise activated the first existing one

#### Scenario: First-time user triggers template distribution
- GIVEN user "carol" has no dashboards
- AND an admin template exists targeting carol's group
- WHEN she sends GET /api/dashboard
- THEN the system MUST create a personal copy of the matching template via `TemplateService::createDashboardFromTemplate()`
- AND the copy MUST be set as her active dashboard
- AND the response MUST return the newly created dashboard with its placements

@e2e exclude out of date since REQ-DASH-040: a template is a starting point only and is never copied or served on a read, so GET /api/dashboard creates no copy and sets no active dashboard from a template. Pinned by tests/Unit/Service/DashboardServiceLifecycleTest.php::testATemplateIsNeverCopiedOnARead and DashboardServiceCreationGoldenTest::testProvisionWithATemplateServesNothing (phpunit). The scenario text needs a spec-drift fix.

#### Scenario: First-time user with no template gets default dashboard
- GIVEN user "dave" has no dashboards
- AND no admin template matches dave's groups
- AND dave's groups carry a role layout (REQ-RFP-002)
- AND `allowUserDashboards` is true
- WHEN he sends GET /api/dashboard
- THEN the system MUST create a default "My Dashboard" seeded from that role layout
- AND the response MUST return the newly created dashboard
@e2e exclude needs an instance without the seeded `default`-group dashboard (SeedDefaultDashboard), which getEffectiveDashboard() answers before it provisions a personal one; removing it would empty the shared instance. Pinned by tests/Unit/Service/DashboardServiceCreationGoldenTest.php::testProvisionedDashboardPlacements

#### Scenario: First-time user without a template or role layout chooses on the first-visit page
- GIVEN user "dave" has no dashboards and sees none
- AND no admin template matches dave's groups and his groups carry no role layout
- AND `allowUserDashboards` is true
- WHEN he sends GET /api/dashboard, or opens LaunchPad
- THEN the system MUST NOT create a dashboard for him; the answer has no dashboard
- AND the shell shows the first-visit page with the starter widgets (REQ-SHELL-005), where he chooses to start with them or empty
- NOTE: until 26 Nov 2026 the read provisioned a "My Dashboard" here, so the drawn first-visit choice (board LpFirstTime) never showed

#### Scenario: First-time user with dashboards disabled and no template
- GIVEN user "eve" has no dashboards
- AND no admin template matches eve's groups
- AND `allowUserDashboards` is false
- WHEN she sends GET /api/dashboard
- THEN the system MUST return null (no dashboard available)
- AND the response MUST return HTTP 404 or an empty result
@e2e exclude needs an instance without the seeded `default`-group dashboard (SeedDefaultDashboard), which is answered first; removing it would empty the shared instance. Pinned by tests/Unit/Service/DashboardServiceCreationGoldenTest.php::testNoTemplateAndNoPersonalDashboardsProvisionsNothing

### Requirement: Update Dashboard (REQ-DASH-004)

Users MUST be able to update the name, description, and grid configuration of their dashboards.

#### Scenario: Update dashboard name and description
- GIVEN user "alice" has dashboard with id 5
- WHEN she sends PUT /api/dashboard/5 with body `{"name": "Updated Work", "description": "New desc"}`
- THEN the system MUST update the name and description
- AND set `updatedAt` to the current timestamp
- AND return HTTP 200 with the updated dashboard object

#### Scenario: Update another user's dashboard
- GIVEN user "alice" has dashboard with id 5
- WHEN user "bob" sends PUT /api/dashboard/5 with body `{"name": "Hacked"}`
- THEN the system MUST return HTTP 403 (via ownership check)
- AND the dashboard MUST NOT be modified

#### Scenario: Update grid columns on a dashboard with existing widgets
- GIVEN user "alice" has dashboard id 5 with `gridColumns: 12` and 4 widget placements
- WHEN she sends PUT /api/dashboard/5 with body `{"gridColumns": 6}`
- THEN the system MUST update `gridColumns` to 6
- AND widget placements that exceed the new column count SHOULD be repositioned or flagged for re-layout
- NOTE: Grid reflow is NOT currently implemented. Widgets exceeding the new column count remain at their positions.

#### Scenario: Update permission_level on a user dashboard
- GIVEN user "alice" has a personal dashboard with `permissionLevel: full`
- WHEN she sends PUT /api/dashboard/5 with body `{"permissionLevel": "view_only"}`
- THEN the system MUST ignore the `permissionLevel` field
- AND the permissionLevel MUST remain "full"
- NOTE: `applyDashboardUpdates()` does not handle `permissionLevel` -- it only processes `name`, `description`, `gridColumns`, and `placements`.

#### Scenario: Batch update placement positions via dashboard update
- GIVEN user "alice" has dashboard id 5 with 4 widget placements
- WHEN she sends PUT /api/dashboard/5 with body containing a `placements` array of updated positions
- THEN the system MUST update all placement positions via `placementMapper->updatePositions()`
- AND this enables efficient grid saves after drag-and-drop rearrangement

### Requirement: Delete Dashboard (REQ-DASH-005)

Users MUST be able to delete their own dashboards with proper cascade deletion of associated data.

#### Scenario: Delete a dashboard
- GIVEN user "alice" has dashboard id 5 with 3 widget placements
- WHEN she sends DELETE /api/dashboard/5
- THEN the system MUST delete the dashboard
- AND all associated widget placements MUST be cascade-deleted via `placementMapper->deleteByDashboardId()`
- AND the response MUST return HTTP 200

#### Scenario: Delete the active dashboard
- GIVEN user "alice" has dashboard id 5 marked as active and dashboard id 6 as inactive
- WHEN she sends DELETE /api/dashboard/5
- THEN the system MUST delete dashboard 5
- AND the system does NOT automatically activate dashboard 6
- NOTE: Auto-activation after delete is NOT currently implemented. The next GET /api/dashboard resolves the dashboard to open per REQ-DASH-018.

#### Scenario: Delete another user's dashboard
- GIVEN user "alice" has dashboard id 5
- WHEN user "bob" sends DELETE /api/dashboard/5
- THEN the system MUST return HTTP 403
- AND the dashboard MUST NOT be deleted

#### Scenario: Delete the last remaining dashboard
- GIVEN user "alice" has only 1 dashboard (id 5)
- WHEN she sends DELETE /api/dashboard/5
- THEN the system MUST delete the dashboard
- AND subsequent GET /api/dashboards MUST return an empty array

- NOTE: Personal dashboards created via REQ-DASH-020 (fork) share uploaded resource URLs (e.g. `tileIcon` values starting with `/apps/launchpad/resource/...`) with the dashboard they were forked from. Deleting the fork does NOT delete the shared resource record — the resource lifecycle is managed by the resource-uploads capability independently of dashboard deletion. See REQ-DASH-022 for the full fork-resource contract.

#### Scenario: Delete does not check permission level
- GIVEN user "alice" has a view-only dashboard id 5 (based on a template with `permissionLevel: "view_only"`)
- WHEN she sends DELETE /api/dashboard/5
- THEN the system MUST allow the deletion
- AND users MUST always have the right to remove dashboards from their account regardless of permission level

### Requirement: Activate Dashboard (REQ-DASH-006)

Users MUST be able to set one of their dashboards as the active dashboard, ensuring only one is active at a time.

#### Scenario: Activate a dashboard
- GIVEN user "alice" has dashboard "Work" (id 5, active) and "Personal" (id 6, inactive)
- WHEN she sends POST /api/dashboard/6/activate
- THEN dashboard 6 MUST have `isActive: 1`
- AND dashboard 5 MUST have `isActive: 0` (via `DashboardMapper::setActive()` which deactivates all others first)
- AND the response MUST return HTTP 200 with the newly activated dashboard

#### Scenario: Activate an already active dashboard
- GIVEN user "alice" has dashboard "Work" (id 5, active)
- WHEN she sends POST /api/dashboard/5/activate
- THEN the system MUST return HTTP 200 (idempotent operation)
- AND dashboard 5 MUST remain active

#### Scenario: Activate another user's dashboard
- GIVEN user "alice" has dashboard id 5
- WHEN user "bob" sends POST /api/dashboard/5/activate
- THEN the system MUST return HTTP 403

#### Scenario: Only one active dashboard per user
- GIVEN user "alice" has 5 dashboards
- WHEN she activates dashboard id 8
- THEN exactly one dashboard (id 8) MUST have `isActive: 1`
- AND all other 4 dashboards MUST have `isActive: 0`

#### Scenario: Choosing a dashboard in More activates it
- GIVEN user "alice" has two personal dashboards and "Work" is active
- WHEN she opens More and chooses "Personal"
- THEN the page MUST send POST /api/dashboard/{id}/activate for "Personal"

### Requirement: Dashboard Name Validation (REQ-DASH-007)

Dashboard names MUST be validated for length and content.

#### Scenario: Name length validation
- GIVEN a logged-in user
- WHEN they create a dashboard with a name exceeding 255 characters
- THEN the system MUST return HTTP 400 with a validation error
- AND dashboard names MUST be between 1 and 255 characters
- NOTE: Name length validation is NOT currently implemented
@e2e exclude never built: nothing on the create path checks the name's length, resolveCreateParams() and resolveCreateBody() pass the name through as given and DashboardFactory::create() sets it unchecked; no unit test pins a limit

#### Scenario: Duplicate dashboard names allowed
- GIVEN user "alice" already has a dashboard named "Work"
- WHEN she creates another dashboard named "Work"
- THEN the system MUST allow this (dashboard names are not unique per user)
- AND the two dashboards MUST be distinguishable by their id and uuid

#### Scenario: Empty name defaults to "My Dashboard"
- GIVEN a logged-in user
- WHEN they create a dashboard without providing a name
- THEN the system MUST use the default name "My Dashboard"
- AND the dashboard MUST be created successfully

### Requirement: Dashboard Type Enforcement (REQ-DASH-008)

The `type` field MUST distinguish between user-created dashboards and admin templates, with appropriate access controls.

#### Scenario: Users cannot create admin_template type dashboards
- GIVEN a non-admin user "alice"
- WHEN she sends POST /api/dashboard with body `{"name": "Fake Template", "type": "admin_template"}`
- THEN the system MUST ignore the `type` field (defaulting to "user" via `DashboardFactory::create()`)
- AND the created dashboard MUST have `type: user`

#### Scenario: Admin creates a template dashboard
- GIVEN a Nextcloud admin user
- WHEN they send POST /api/admin/templates with template data
- THEN the system MUST create a dashboard with `type: admin_template`
- AND the template dashboard MUST NOT appear in regular users' GET /api/dashboards responses

#### Scenario: Template-derived dashboards have type "user"
- GIVEN an admin template "Company Dashboard" is distributed to user "alice"
- WHEN the system creates a copy for alice via `TemplateService::createDashboardFromTemplate()`
- THEN the copy MUST have `type: "user"` (NOT "admin_template")
- AND `basedOnTemplate` MUST reference the source template's ID

### Requirement: Dashboard Resolution Chain (REQ-DASH-009)

The system MUST resolve the effective dashboard of GET /api/dashboard through the chain of REQ-DASH-018, in the same order as the workspace page. REQ-DASH-018 supersedes the earlier active-first chain of this requirement.

#### Scenario: Active dashboard found immediately
- GIVEN user "alice" chose Set as default on a dashboard she can still see
- AND a template exists that would apply to her
- WHEN GET /api/dashboard is called
- THEN that dashboard MUST be returned (REQ-DASH-018 step 1)
- AND no template distribution or default creation logic MUST be triggered

#### Scenario: No active dashboard but existing dashboards
- GIVEN user "alice" has personal dashboards, none active, and no start dashboard
- AND her primary group or the `default` group has a default group-shared dashboard
- WHEN GET /api/dashboard is called
- THEN that group-shared dashboard MUST be returned (REQ-DASH-018 steps 2-3), not her last-used one

#### Scenario: No dashboards at all with template available
- GIVEN user "alice" has no dashboards
- AND a matching admin template exists
- WHEN GET /api/dashboard is called
- THEN the template MUST NOT be served and no copy of it MUST be made (admin-templates REQ-TMPL-025, "Opening Launchpad makes no copy")
- AND the resolution continues with the group and organisation defaults (REQ-DASH-018 steps 2-3)

### Requirement: Dashboard Serialization (REQ-DASH-010)

Dashboard objects MUST be consistently serialized across all API responses.

#### Scenario: Dashboard object includes all fields
- GIVEN a dashboard exists
- WHEN it is returned via any API endpoint
- THEN the serialized object MUST include all fields: id, uuid, userId, name, description, type, basedOnTemplate, gridColumns, permissionLevel, targetGroups, isDefault, isActive, createdAt, updatedAt

#### Scenario: Null fields are included in serialization
- GIVEN a dashboard with `description: null` and `basedOnTemplate: null`
- WHEN the dashboard is serialized
- THEN both `description` and `basedOnTemplate` MUST be present in the JSON with null values

#### Scenario: Timestamp format consistency
- GIVEN a dashboard with `createdAt` and `updatedAt` set
- WHEN the dashboard is serialized
- THEN timestamps MUST be in "Y-m-d H:i:s" format (e.g., "2026-03-20 14:30:00")

### Requirement: REQ-DASH-011 Group-shared dashboard type

The system MUST support a third dashboard type `group_shared` in addition to `user` and `admin_template`. A group-shared dashboard is owned by an administrator, scoped to one Nextcloud group via a `groupId` field, and rendered live (not copied) to every member of that group. Edits made by an administrator MUST be visible to all group members on their next page load.

#### Scenario: Create a group-shared dashboard

- GIVEN a logged-in administrator "admin" and a Nextcloud group "marketing"
- WHEN admin sends `POST /api/dashboards/group/marketing` with body `{"name": "Marketing Overview"}`
- THEN the system MUST create a dashboard record with `type = 'group_shared'`, `groupId = 'marketing'`, and `userId = null`
- AND the response MUST return HTTP 201 with the new dashboard

#### Scenario: Non-admin cannot create a group-shared dashboard

- GIVEN a logged-in user "alice" who is not an administrator and has no LaunchPad Admin or Editor role
- WHEN she sends `POST /api/dashboards/group/marketing` with any body
- THEN the system MUST return HTTP 403

#### Scenario: Group-shared dashboard appears for every group member

- GIVEN admin has created a group-shared dashboard `D1` with `groupId = 'marketing'`
- AND user "bob" is a member of group "marketing"
- WHEN bob calls `GET /api/dashboards/visible`
- THEN the response MUST include `D1`

#### Scenario: Group-shared dashboards are read-only for non-admins

- GIVEN bob (non-admin) is viewing group-shared dashboard `D1`
- WHEN he sends `PUT /api/dashboards/group/marketing/{D1.uuid}` with any body
- THEN the system MUST return HTTP 403
- AND the dashboard MUST NOT be modified

#### Scenario: Direct mutation via personal endpoint is rejected

- GIVEN bob (non-admin) is viewing group-shared dashboard `D1` (owner type `group_shared`)
- WHEN he sends `PUT /api/dashboard/{D1.id}` (the personal endpoint)
- THEN the system MUST return HTTP 403 (ownership check fails — `D1.userId` is null, not bob)

#### Scenario: Invariant — `group_shared` requires `groupId`

- GIVEN any caller attempts to insert a dashboard row with `type='group_shared'` and `groupId IS NULL`
- THEN the system MUST throw `\InvalidArgumentException` (enforced by `DashboardFactory::create()`)
- AND no row MUST be persisted
@e2e exclude no HTTP route can create a group_shared dashboard without a groupId (the group is a required path segment of POST /api/dashboards/group/{groupId}), so this is an internal factory invariant; pinned by tests/Unit/Service/DashboardFactoryGroupSharedTest.php::testCreateGroupSharedRequiresGroupId and ::testCreateGroupSharedRejectsEmptyGroupId

#### Scenario: Invariant — non-`group_shared` types must not have a `groupId`

- GIVEN any caller attempts to insert a dashboard with `type='user'` and `groupId='marketing'`
- THEN the system MUST throw `\InvalidArgumentException`
- AND no row MUST be persisted
@e2e exclude no HTTP route passes a groupId to a user-type create (POST /api/dashboard takes none), so this is an internal factory invariant; pinned by tests/Unit/Service/DashboardFactoryGroupSharedTest.php::testCreateUserTypeRejectsGroupId

### Requirement: REQ-DASH-012 Default-group sentinel

The system MUST recognise the literal `groupId = 'default'` as a synthetic group meaning "visible to all users", regardless of their actual group membership. Group-shared dashboards with `groupId = 'default'` MUST be returned by every user's `/api/dashboards/visible` query in addition to the dashboards from groups they belong to.

#### Scenario: Default-group dashboard visible to user with no matching groups

- GIVEN admin has created group-shared dashboards: `D-default` with `groupId='default'` and `D-eng` with `groupId='engineering'`
- AND user "carol" belongs only to group "support"
- WHEN she calls `GET /api/dashboards/visible`
- THEN the response MUST include `D-default`
- AND MUST NOT include `D-eng`

#### Scenario: 'default' is not a real Nextcloud group

- GIVEN admin sends `POST /api/dashboards/group/default` with body `{"name": "Welcome"}`
- THEN the system MUST accept the request even when no Nextcloud group with id "default" exists
- AND the dashboard MUST be created with `groupId = 'default'`

#### Scenario: Default-group dashboard carries `source: 'default'` not `source: 'group'`

- GIVEN a default-group dashboard `D-default` exists
- AND user "alice" is also a member of a real group (so `D-default` could in theory be tagged either way)
- WHEN she calls `GET /api/dashboards/visible`
- THEN `D-default` MUST appear in the response with `source: 'default'`
- AND MUST NOT appear with `source: 'group'`

### Requirement: REQ-DASH-013 Visible-to-user resolution

The system MUST expose `GET /api/dashboards/visible` that returns the union of three dashboard sets, deduplicated by UUID, in this priority order:

1. Personal `user`-type dashboards owned by the current user
2. `group_shared` dashboards whose `groupId` matches one of the user's Nextcloud groups
3. `group_shared` dashboards whose `groupId = 'default'`

Each returned dashboard MUST carry an additional `source` field with values `'user'`, `'group'`, or `'default'` so the frontend can route subsequent edits to the correct endpoint.

#### Scenario: Source field discriminates origin

- GIVEN user "alice" has 1 personal dashboard, 2 group-shared dashboards in groups she belongs to, and 1 default-group dashboard exists
- WHEN she calls `GET /api/dashboards/visible`
- THEN the response MUST contain 4 dashboards
- AND each MUST carry exactly one of `source: 'user' | 'group' | 'default'`
- AND the personal dashboard MUST have `source: 'user'`

#### Scenario: Deduplication by UUID

- GIVEN a group-shared dashboard exists where the user is a member of the targeted group AND that same dashboard's UUID also appears in another result set (rare edge case from a future multi-group support or a misconfigured fixture)
- WHEN she calls `GET /api/dashboards/visible`
- THEN it MUST appear only once in the response
@e2e exclude the GIVEN cannot be built through the API: a group-shared row reaches a user through her groups or the `default` sentinel only, and it cannot be shared to her because DashboardShareService::assertOwner() needs an owner; the mapper's UUID dedup is pinned by tests/Unit/Db/DashboardMapperGroupSharedTest.php::testFindVisibleToUserDeduplicatesByUuid

#### Scenario: User with no personal dashboards still gets visible result

- GIVEN user "dave" has zero personal dashboards
- AND he is a member of group "engineering" which has 1 group-shared dashboard
- AND 1 default-group dashboard exists
- WHEN he calls `GET /api/dashboards/visible`
- THEN the response MUST contain 2 dashboards (the engineering one with `source='group'`, the default one with `source='default'`)

#### Scenario: User with no groups and no defaults gets only personal

- GIVEN user "eve" has 1 personal dashboard
- AND she belongs to no groups
- AND no default-group dashboards exist
- WHEN she calls `GET /api/dashboards/visible`
- THEN the response MUST contain exactly 1 dashboard with `source='user'`
@e2e exclude needs an instance with no `default`-group dashboard at all, and SeedDefaultDashboard seeds one; removing it would empty the shared instance. Pinned by tests/Unit/Db/DashboardMapperGroupSharedTest.php::testFindVisibleToUserZeroGroupsPersonalAndDefault and ::testFindVisibleToUserNothingReturnsEmpty

#### Scenario: Admin gets group-shared dashboards as `source='group'` even though they own them

- GIVEN admin "root" created group-shared dashboard `D1` in group "marketing"
- AND admin "root" is a member of group "marketing"
- WHEN admin "root" calls `GET /api/dashboards/visible`
- THEN `D1` MUST appear with `source='group'` (not `source='user'`)
- NOTE: ownership of `group_shared` dashboards is admin-collective, not per-user — the `userId` column is null on these rows

### Requirement: REQ-DASH-014 Group-shared dashboard mutation endpoints

The system MUST expose CRUD endpoints scoped to a group:

- `GET /api/dashboards/group/{groupId}` — list group-shared dashboards in that group (any logged-in user can list)
- `POST /api/dashboards/group/{groupId}` — create a new one: a Nextcloud administrator or a LaunchPad Admin for any group, an Editor for a group they belong to (Ruben, 21 Nov 2026). An Editor cannot create one for the `default` group, which means everyone. Anyone else gets HTTP 403. The new dashboard has no owner (`userId` null).
- `GET /api/dashboards/group/{groupId}/{uuid}` — get one (any logged-in user)
- `PUT /api/dashboards/group/{groupId}/{uuid}` — update name/layout/icon (admin only)
- `DELETE /api/dashboards/group/{groupId}/{uuid}` — remove (admin only)

#### Scenario: An Editor creates a group dashboard for their own group

- GIVEN bob has the LaunchPad role "editor" and is in group "engineering"
- WHEN he sends `POST /api/dashboards/group/engineering` with `{"name": "Engineering"}`
- THEN the system MUST return HTTP 201 with a `group_shared` dashboard for "engineering"
- AND its `userId` MUST be null

#### Scenario: An Editor cannot create a group dashboard for another group

- GIVEN bob has the LaunchPad role "editor" and is not in group "sales"
- WHEN he sends `POST /api/dashboards/group/sales`
- THEN the system MUST return HTTP 403
- AND no dashboard MUST be created

#### Scenario: Update propagates immediately

- GIVEN admin updates the layout of group-shared dashboard `D1`
- WHEN any group member next loads the workspace page
- THEN the new layout MUST be served (no per-user copy interferes)

#### Scenario: Group-shared dashboard cannot be deleted while it is the last one in the group

- GIVEN group "marketing" has exactly one group-shared dashboard `D1`
- WHEN admin sends `DELETE /api/dashboards/group/marketing/D1.uuid`
- THEN the system MUST return HTTP 400 with `{error: 'Cannot delete the only dashboard in the group'}`
- NOTE: Personal dashboards do NOT have this guard — REQ-DASH-005 deletion remains unrestricted for `user`-type

#### Scenario: Default group is exempt from the last-in-group delete guard

- GIVEN the `default` group has exactly one group-shared dashboard `D-default`
- WHEN admin sends `DELETE /api/dashboards/group/default/D-default.uuid`
- THEN the system MUST delete the dashboard
- AND return HTTP 200
- NOTE: the default group is curated, not user-bound — admins can intentionally clear it
@e2e exclude needs the `default` group to hold exactly one dashboard, but it holds the instance's seeded one, which other specs rely on; deleting one of two would pass without the exemption and prove nothing. Pinned by tests/Unit/Service/DashboardServiceGroupSharedTest.php::testDeleteGroupSharedAllowsLastInDefaultGroup

#### Scenario: Update on a group-shared dashboard rejects userId field changes

- GIVEN admin sends `PUT /api/dashboards/group/marketing/D1.uuid` with body `{"userId": "alice"}`
- THEN the system MUST ignore the `userId` field
- AND `D1.userId` MUST remain null
- AND `D1.type` MUST remain `'group_shared'`

#### Scenario: GroupId mismatch between path and record returns 404

- GIVEN dashboard `D1` has `groupId='marketing'`
- WHEN admin sends `GET /api/dashboards/group/engineering/D1.uuid`
- THEN the system MUST return HTTP 404 (the dashboard does not belong to the group named in the path)

#### Scenario: GET /api/dashboards remains backward-compatible

- GIVEN user "alice" has 2 personal dashboards
- AND admin has created 3 group-shared dashboards visible to her
- WHEN she sends `GET /api/dashboards` (the legacy listing endpoint)
- THEN the response MUST contain only her 2 personal dashboards
- AND MUST NOT contain any of the group-shared ones
- NOTE: clients wanting the union must call `GET /api/dashboards/visible`; this preserves REQ-DASH-002 semantics for older API consumers

#### Scenario: Group-shared dashboard serialisation includes `groupId`

- GIVEN a group-shared dashboard `D1` is returned via any endpoint
- WHEN the JSON payload is inspected
- THEN it MUST contain `groupId` equal to the dashboard's group ID (a non-null string)
- AND personal / admin_template dashboards in any payload MUST contain `groupId: null`

### Requirement: REQ-DASH-015 Single default group-shared dashboard per group

Within each group (including the synthetic `'default'` group), at most one `group_shared` dashboard MAY have `isDefault = 1`. Switching a dashboard to default MUST atomically clear the flag on any other dashboard in the same group. The transition MUST run inside a single database transaction so concurrent calls cannot leave two dashboards with `isDefault = 1` in the same group.

#### Scenario: Setting default flips others off

- GIVEN group "marketing" has 3 group-shared dashboards: `A` (`isDefault=1`), `B`, `C`
- WHEN admin sends `POST /api/dashboards/group/marketing/default` with body `{"uuid": "<C.uuid>"}`
- THEN `C.isDefault` MUST become `1`
- AND `A.isDefault` MUST become `0`
- AND `B.isDefault` MUST remain `0`

#### Scenario: Default cannot be set across groups

- GIVEN dashboard `D1` has `groupId = 'marketing'`
- WHEN admin sends `POST /api/dashboards/group/sales/default` with body `{"uuid": "<D1.uuid>"}`
- THEN the system MUST return HTTP 404
- AND no `isDefault` flag MUST be modified on any dashboard

#### Scenario: Setting non-existent dashboard as default

- GIVEN group "marketing" exists with no dashboards (or no dashboard with the given uuid)
- WHEN admin sends `POST /api/dashboards/group/marketing/default` with a uuid that does not match any dashboard in the group
- THEN the system MUST return HTTP 404

#### Scenario: Non-admin cannot set default

- GIVEN user "alice" who is not an administrator
- WHEN she sends `POST /api/dashboards/group/marketing/default` with any body
- THEN the system MUST return HTTP 403
- AND no `isDefault` flag MUST be modified

#### Scenario: Transaction safety under concurrent calls

- GIVEN group "marketing" has 3 group-shared dashboards `A`, `B`, `C` with `A.isDefault=1`
- WHEN two admins concurrently send `POST /api/dashboards/group/marketing/default` with body `{"uuid": "<B.uuid>"}` and `{"uuid": "<C.uuid>"}` respectively
- THEN exactly one of `B` or `C` MUST end up with `isDefault=1`
- AND the other two dashboards in the group MUST have `isDefault=0`
- AND no row MUST be left with `isDefault=1` for two different uuids in the same group

### Requirement: REQ-DASH-016 New group-shared dashboards default to non-default

When a `group_shared` dashboard is created via `POST /api/dashboards/group/{groupId}`, the system MUST set `isDefault = 0` regardless of any `isDefault` field present in the request body. Promoting a dashboard to default requires an explicit `POST /api/dashboards/group/{groupId}/default` call.

#### Scenario: Create-then-no-default

- GIVEN group "marketing" has no dashboards
- WHEN admin sends `POST /api/dashboards/group/marketing` with body `{"name": "First"}`
- THEN the resulting dashboard MUST have `isDefault = 0`
- AND no other dashboard MUST be created with `isDefault = 1`

#### Scenario: Create payload cannot smuggle isDefault

- GIVEN group "marketing" has no dashboards
- WHEN admin sends `POST /api/dashboards/group/marketing` with body `{"name": "Sneaky", "isDefault": 1}`
- THEN the resulting dashboard MUST have `isDefault = 0`
- AND the `isDefault` field in the request body MUST be ignored by `DashboardService::saveGroupShared`

#### Scenario: First dashboard in a group is not auto-promoted

- GIVEN group "engineering" has zero group-shared dashboards
- WHEN admin creates the first group-shared dashboard `D1` via `POST /api/dashboards/group/engineering`
- THEN `D1.isDefault` MUST be `0`
- AND the active-dashboard resolution chain MUST fall through to "first by sortOrder" semantics rather than implicitly promoting `D1`

### Requirement: REQ-DASH-017 Default flag survives admin edits

Updates to a group-shared dashboard via `PUT /api/dashboards/group/{groupId}/{uuid}` MUST NOT change the `isDefault` flag, regardless of payload contents. The flag is only mutated by the dedicated `POST /api/dashboards/group/{groupId}/default` endpoint.

#### Scenario: PUT cannot flip the default off

- GIVEN dashboard `A` has `isDefault = 1`
- WHEN admin sends `PUT /api/dashboards/group/marketing/<A.uuid>` with body `{"name": "Renamed", "isDefault": 0}`
- THEN `A.name` MUST become "Renamed"
- AND `A.isDefault` MUST remain `1`

#### Scenario: PUT cannot flip the default on

- GIVEN dashboard `B` has `isDefault = 0`
- AND dashboard `A` in the same group has `isDefault = 1`
- WHEN admin sends `PUT /api/dashboards/group/marketing/<B.uuid>` with body `{"name": "Renamed", "isDefault": 1}`
- THEN `B.name` MUST become "Renamed"
- AND `B.isDefault` MUST remain `0`
- AND `A.isDefault` MUST remain `1`

### Requirement: REQ-DASH-018 Active-dashboard resolution chain (multi-scope)

When the workspace page renders for a user at `/apps/launchpad/` without naming a dashboard, the system MUST resolve
which dashboard to open by walking the following precedence and stopping at the first match (board LpToday: launchpad
opens on the start page unless the person chose another start dashboard):

1. The person's chosen start dashboard: the dashboard whose UUID equals their `default_dashboard_uuid` preference (set
   with Set as default in the More menu), IF that dashboard is currently visible to the user (per REQ-DASH-013).
2. The `group_shared` dashboard with `isDefault = 1` in the user's primary group (per REQ-DASH-015).
3. The `group_shared` dashboard with `isDefault = 1` in the synthetic `'default'` group: the start page Vandaag
   (default-widget-bundle REQ-DWB-008).
4. The first `group_shared` dashboard (by `sortOrder` ascending, then `createdAt`) in the user's primary group.
5. The first `group_shared` dashboard in the `'default'` group.
6. The user's first personal `user`-type dashboard (by `sortOrder`, then `createdAt`).
7. `null`: the workspace page MUST then render an empty-state with a "Create your first dashboard" affordance.

The last-used dashboard (`active_dashboard_uuid`, REQ-DASH-019) MUST NOT decide which dashboard opens. A URL that names a
dashboard (`/apps/launchpad/<slug>`, `/apps/launchpad/dashboards/<id>`) MUST open that dashboard, as before.

The resolver MUST attach a `source` field to the returned dashboard descriptor with one of `'user'`, `'group'`,
`'default'`. REQ-DASH-018 supersedes REQ-DASH-009 for the workspace boot path; `GET /api/dashboard` MUST follow the same
order.

#### Scenario: The start page wins over the last-used dashboard

- **GIVEN** Pieter has no start dashboard of his own, and the `default` group's default is Vandaag
- **AND** he opened "Team Vergunningen" from the More menu yesterday
- **WHEN** he opens `/apps/launchpad/`
- **THEN** the dashboard shown MUST be Vandaag with `source = 'default'`

#### Scenario: Honoured user preference

- **GIVEN** Pieter chose Set as default on "Mijn werkplek"
- **WHEN** he opens `/apps/launchpad/`
- **THEN** the dashboard shown MUST be "Mijn werkplek" with `source = 'user'`

#### Scenario: Stale preference is silently cleared

- **GIVEN** Pieter's start dashboard was a group dashboard that has been deleted
- **WHEN** he opens `/apps/launchpad/`
- **THEN** his `default_dashboard_uuid` MUST be cleared and the page MUST open Vandaag without an error

#### Scenario: Group default wins over default-group default

- **GIVEN** Bob belongs to "engineering", which has a default dashboard `E`, and Bob has no start dashboard
- **WHEN** he opens `/apps/launchpad/`
- **THEN** the dashboard shown MUST be `E` with `source = 'group'`

#### Scenario: Falls through to default group when primary group has no dashboards

- **GIVEN** Carol belongs to "support", which has no group dashboards, and the `default` group's default is Vandaag
- **AND** Carol has no start dashboard
- **WHEN** she opens `/apps/launchpad/`
- **THEN** the dashboard shown MUST be Vandaag with `source = 'default'`

#### Scenario: A link still opens its dashboard

- **GIVEN** Pieter has no start dashboard
- **WHEN** he opens `/apps/launchpad/team-vergunningen`
- **THEN** "Team Vergunningen" MUST open, and a later visit to `/apps/launchpad/` MUST open Vandaag

#### Scenario: Empty state when no dashboards exist anywhere

- **GIVEN** a brand-new launchpad install with no dashboards of any type
- **WHEN** any user opens the workspace page
- **THEN** the resolver MUST return `null`, the initial state MUST carry `activeDashboardId: ''` and the page MUST render
  the empty state

### Requirement: REQ-DASH-019 Persist active-dashboard preference

The system MUST expose `POST /api/dashboards/active` accepting `{uuid: string}`. On success it MUST persist the value to the user's `active_dashboard_uuid` preference (stored in `oc_preferences` via `IConfig::setUserValue`).

#### Scenario: Save preference

- GIVEN user "alice" is logged in
- WHEN she sends `POST /api/dashboards/active` with body `{"uuid": "abc-123"}`
- THEN her `active_dashboard_uuid` preference MUST become `"abc-123"`
- AND the response MUST be HTTP 200 `{status: 'success'}`

#### Scenario: Empty uuid clears the preference

- GIVEN alice has a saved preference
- WHEN she sends `POST /api/dashboards/active` with body `{"uuid": ""}`
- THEN her `active_dashboard_uuid` preference MUST be cleared (next page load falls through the chain from step 2)

#### Scenario: No existence check on write

- GIVEN alice sends `POST /api/dashboards/active` with body `{"uuid": "does-not-exist"}`
- THEN the system MUST accept the write (HTTP 200)
- NOTE: The resolver's stale-preference path (REQ-DASH-018 scenario "stale preference is silently cleared") will silently clear it on next render. We deliberately do not validate on write to keep the endpoint cheap.

### Requirement: REQ-DASH-020 Fork any visible dashboard as a personal copy

The system MUST expose `POST /api/dashboards/{uuid}/fork` that creates a new `user`-type dashboard owned by the calling user, deep-copying all widget placements from the source. The new dashboard MUST become the user's active dashboard. Forking MUST be gated on the admin setting `allow_user_dashboards = '1'`; otherwise the endpoint MUST return HTTP 403.

#### Scenario: Fork a group-shared dashboard

- GIVEN admin setting `allow_user_dashboards = '1'`
- AND user "alice" can read group-shared dashboard `S` (groupId='marketing') containing 4 widget placements
- WHEN she sends `POST /api/dashboards/{S.uuid}/fork` with body `{"name": "My Marketing"}`
- THEN the system MUST create a new dashboard `F` with `userId = 'alice'`, `type = 'user'`, `groupId = null`, `isDefault = 0`, `isActive = 1` (and all other alice-owned dashboards deactivated), `gridColumns = S.gridColumns`, and `name = "My Marketing"`
- AND `F` MUST contain 4 widget placements that are byte-for-byte clones of `S`'s placements (same gridX/Y/W/H, customTitle, styleConfig, tile fields) with new placement IDs and `dashboardId = F.id`
- AND `S` MUST remain unchanged
- AND the response MUST be HTTP 201 with the full `F` payload

#### Scenario: Fork uses a default name when none provided

- GIVEN dashboard `S` has `name = "Marketing Overview"`
- WHEN alice sends `POST /api/dashboards/{S.uuid}/fork` with empty body
- THEN the new dashboard's `name` MUST be `"My copy of Marketing Overview"` (translated string `t('My copy of {name}', {name: S.name})`)

#### Scenario: Fork is gated on admin setting

- GIVEN admin setting `allow_user_dashboards = '0'`
- WHEN alice sends `POST /api/dashboards/{S.uuid}/fork` with any body
- THEN the system MUST return HTTP 403 with the stable error envelope `{status: 'error', error: 'personal_dashboards_disabled', message: 'Personal dashboards are not enabled by your administrator'}` (REQ-ASET-003 cross-reference)

#### Scenario: Cannot fork a dashboard you cannot read

- GIVEN group-shared dashboard `T` exists in group "executives" and alice does NOT belong to that group
- WHEN alice sends `POST /api/dashboards/{T.uuid}/fork`
- THEN the system MUST return HTTP 404 (do not leak existence)

#### Scenario: Forking a personal dashboard creates an independent duplicate

- GIVEN alice already has personal dashboard `P` with 2 placements
- WHEN she sends `POST /api/dashboards/{P.uuid}/fork`
- THEN the system MUST create a new dashboard `P2` that is a deep clone of `P`
- AND mutating `P2` MUST NOT affect `P` (and vice versa)

### Requirement: REQ-DASH-021 Fork is transactional

The fork operation MUST execute inside a single database transaction. If any part fails (placement insert, deactivation of other dashboards, etc.) the entire fork MUST be rolled back and HTTP 500 returned.

#### Scenario: Partial-failure rollback

- GIVEN any database error occurs while inserting cloned placements
- WHEN the fork endpoint catches the error
- THEN the new dashboard row MUST also be removed (transaction rolled back)
- AND `S`'s placements MUST remain visible to alice
- AND alice's previously active dashboard (if any) MUST remain active
@e2e exclude needs a database error injected while the cloned placements are inserted, which a live instance cannot be made to raise on demand; pinned by tests/Unit/Service/DashboardServiceForkTest.php::testForkRollsBackOnPlacementCloneFailure

### Requirement: REQ-DASH-022 Fork does not duplicate uploaded resources

When cloned placements reference uploaded resources (e.g. `tileIcon` URLs starting with `/apps/launchpad/resource/...`, or widget content fields with similar URLs), the fork MUST keep the same URL — it MUST NOT duplicate the underlying resource bytes. Both dashboards then reference the shared resource record.

#### Scenario: Shared resource reference

- GIVEN dashboard `S` has a tile placement with `tileIcon = '/apps/launchpad/resource/abc123.png'`
- WHEN alice forks `S`
- THEN `F`'s corresponding placement MUST have `tileIcon = '/apps/launchpad/resource/abc123.png'` (same URL)
- AND no new file MUST be created in app data

### Requirement: REQ-DASH-023 Dashboard hierarchy and parent relationship

The system MUST support an optional parent-child hierarchy among dashboards. Each dashboard MAY have a parent dashboard specified by UUID in a nullable `parentUuid` column. Dashboards with no parent are root-level dashboards. A dashboard MAY have unlimited children, but the total depth (root + descendants) MUST NOT exceed 5 levels.

#### Scenario: Create a child dashboard

- GIVEN user "alice" has a root dashboard "Marketing" with UUID `uuid-marketing`
- WHEN she sends POST /api/dashboard with body `{"name": "Q1 Campaigns", "parentUuid": "uuid-marketing"}`
- THEN the system MUST create a dashboard with `parentUuid = "uuid-marketing"`
- AND the dashboard's depth-from-root MUST be 2 (root + 1 child)
- AND the response MUST return HTTP 201 with the new dashboard object

#### Scenario: Root dashboard has null parent

- GIVEN user "alice" creates a dashboard without specifying `parentUuid`
- WHEN she sends POST /api/dashboard with body `{"name": "Marketing"}`
- THEN the system MUST set `parentUuid = null`
- AND the dashboard MUST be a root-level dashboard

#### Scenario: Non-existent parent returns 400

- GIVEN a user "alice"
- WHEN she sends POST /api/dashboard with body `{"name": "Child", "parentUuid": "uuid-nonexistent"}`
- THEN the system MUST return HTTP 400 with `{error: "Parent dashboard not found"}`
- AND no dashboard MUST be created

#### Scenario: Changing parent moves the subtree

- GIVEN user "alice" has dashboard tree: "Marketing" > "Q1 Campaigns" (child)
- WHEN she sends PUT /api/dashboard/q1-campaigns-id with body `{"parentUuid": "uuid-finance"}`
- THEN the system MUST move "Q1 Campaigns" under "Finance"
- AND the dashboard's `parentUuid` MUST be updated to `uuid-finance`
- AND the computed path MUST change from `/marketing/q1-campaigns` to `/finance/q1-campaigns`

#### Scenario: Reading a dashboard includes parent reference

- GIVEN dashboard "Q1 Campaigns" with `parentUuid = "uuid-marketing"`
- WHEN the dashboard is fetched via GET /api/dashboard/{id}
- THEN the response MUST include `parentUuid: "uuid-marketing"`

#### Scenario: Null parent is preserved in serialization

- GIVEN a root dashboard with `parentUuid = null`
- WHEN the dashboard is serialized
- THEN the JSON MUST include `parentUuid: null`

### Requirement: REQ-DASH-024 Slug uniqueness and path resolution

Each dashboard MUST have a `slug` field — a URL-safe string unique among its siblings (dashboards sharing the same parent). Slugs are auto-generated from the dashboard name if not supplied, and MAY be manually overridden. Slugs are used to form human-readable paths like `/marketing/campaigns/q1`.

#### Scenario: Slug auto-generation from name

- GIVEN a user "alice" creates a dashboard with name "Q1 Campaigns" and no explicit slug
- WHEN she sends POST /api/dashboard with body `{"name": "Q1 Campaigns"}`
- THEN the system MUST auto-generate `slug = "q1-campaigns"` (lowercased, spaces to dashes, max 128 chars)
- AND the slug MUST be stored in the database

#### Scenario: Slug uniqueness among siblings

- GIVEN user "alice" has a parent dashboard "Marketing" with child "Q1 Campaigns" (slug `q1-campaigns`)
- WHEN she sends POST /api/dashboard with body `{"name": "Q1 Campaigns", "parentUuid": "uuid-marketing"}` (attempting to create a second sibling with the same slug)
- THEN the system MUST return HTTP 400 with `{error: "Slug must be unique among siblings"}`
- AND no dashboard MUST be created

#### Scenario: Custom slug override

- GIVEN a user "alice"
- WHEN she sends POST /api/dashboard with body `{"name": "Q1 Campaigns", "slug": "q1-custom"}`
- THEN the system MUST use the supplied slug `q1-custom`
- AND NOT auto-generate one from the name

#### Scenario: Slug validation characters

- GIVEN a user "alice"
- WHEN she sends POST /api/dashboard with body `{"slug": "q1 campaigns!"}`
- THEN the system MUST reject the slug and return HTTP 400
- AND slugs MUST only allow alphanumeric, dash, and underscore characters

#### Scenario: Reading a dashboard includes slug

- GIVEN a dashboard with `slug = "q1-campaigns"`
- WHEN the dashboard is fetched via GET /api/dashboard/{id}
- THEN the response MUST include `slug: "q1-campaigns"`

#### Scenario: Slug update does not auto-regenerate on name change

- GIVEN a dashboard with `name = "Q1 Campaigns"` and `slug = "q1"`
- WHEN user sends PUT /api/dashboard/{id} with body `{"name": "Q2 Campaigns"}` (name change, no slug supplied)
- THEN the system MUST preserve `slug = "q1"`
- AND MUST NOT auto-regenerate the slug to `q2-campaigns`

### Requirement: REQ-DASH-025 Computed path and breadcrumb navigation

The system MUST compute a `path` field on demand (not stored) by joining the slug chain from root to the target dashboard. The system MUST also compute `breadcrumbs` — an ordered list of `{uuid, name, slug}` objects from root to the target dashboard, used for navigation UI.

#### Scenario: Compute path for root dashboard

- GIVEN a root dashboard with `slug = "marketing"`
- WHEN the path is computed
- THEN the path MUST equal `/marketing`

#### Scenario: Compute path for nested dashboard

- GIVEN a dashboard tree: "Marketing" (slug `marketing`) > "Campaigns" (slug `campaigns`) > "Q1" (slug `q1`)
- WHEN the path is computed for "Q1"
- THEN the path MUST equal `/marketing/campaigns/q1`

#### Scenario: Path updates when parent changes

- GIVEN dashboard "Q1" with computed path `/marketing/campaigns/q1`
- WHEN the parent of "Q1" is changed to "Finance" (slug `finance`)
- THEN on next read, the path MUST equal `/finance/q1`

#### Scenario: Breadcrumbs from root to target

- GIVEN dashboard "Q1" in tree "Marketing" > "Campaigns" > "Q1"
- WHEN breadcrumbs are computed
- THEN the breadcrumbs MUST be:
  - `{uuid: "uuid-marketing", name: "Marketing", slug: "marketing"}`
  - `{uuid: "uuid-campaigns", name: "Campaigns", slug: "campaigns"}`
  - `{uuid: "uuid-q1", name: "Q1", slug: "q1"}`
- AND the list MUST be ordered from root to leaf

#### Scenario: Root dashboard has single-item breadcrumbs

- GIVEN a root dashboard with `uuid = "uuid-root"`, `name = "Marketing"`, `slug = "marketing"`
- WHEN breadcrumbs are computed
- THEN the breadcrumbs MUST be a single-item array: `{uuid: "uuid-root", name: "Marketing", slug: "marketing"}`

#### Scenario: Breadcrumbs accessible via API

- GIVEN a dashboard is returned via any GET endpoint
- WHEN the response is inspected
- THEN it SHOULD include a computed `breadcrumbs` field (optional per endpoint; at minimum available via `/api/dashboards/by-path/...`)

### Requirement: REQ-DASH-026 Tree API endpoint

The system MUST expose `GET /api/dashboards/tree` returning the full visible tree of dashboards as a nested structure `{uuid, name, slug, children: [...]}`, allowing the frontend to render collapsible hierarchies.

#### Scenario: Tree endpoint returns nested structure

- GIVEN user "alice" has dashboards: "Marketing" (root) with child "Campaigns", and "Finance" (root) with child "Budget"
- WHEN she sends GET /api/dashboards/tree
- THEN the response MUST contain two root objects in the `children` array:
  - `{uuid: "uuid-marketing", name: "Marketing", slug: "marketing", children: [{uuid: "uuid-campaigns", ...}]}`
  - `{uuid: "uuid-finance", name: "Finance", slug: "finance", children: [{uuid: "uuid-budget", ...}]}`
- AND each node MUST include `uuid`, `name`, `slug`, and `children` (empty array if no children)

#### Scenario: Tree endpoint respects user ownership

- GIVEN user "alice" has 3 root dashboards and user "bob" has 2 root dashboards
- WHEN alice sends GET /api/dashboards/tree
- THEN the response MUST include only alice's 3 root dashboards (and their subtrees)
- AND bob's dashboards MUST NOT be included

#### Scenario: Tree endpoint includes sort order

- GIVEN user "alice" has root dashboards with `sortOrder = 10, 5, 20` and same parent
- WHEN she sends GET /api/dashboards/tree
- THEN the `children` array MUST be sorted by `sortOrder` (5, 10, 20)
- AND ties MUST be broken alphabetically by `name`

#### Scenario: Empty tree returns empty children array

- GIVEN user "bob" has no dashboards
- WHEN he sends GET /api/dashboards/tree
- THEN the response MUST be an empty array (or `{children: []}` depending on schema)
@e2e exclude a fresh account on the shared instance still sees the instance-wide default group dashboard that SeedDefaultDashboard provisions, so its tree is never empty without emptying the shared instance; the empty case is pinned by tests/Unit/Service/DashboardTreeServiceTest.php::testGetFilteredTreeWithEmptyUuidsReturnsEmpty

### Requirement: REQ-DASH-027 Path-based dashboard resolution

The system MUST expose `GET /api/dashboards/by-path/{*path}` to resolve a slug chain (e.g., `/marketing/campaigns/q1`) to the dashboard at that location, returning the dashboard object with computed breadcrumbs and path.

#### Scenario: Resolve path to dashboard

- GIVEN user "alice" has dashboard tree "Marketing" > "Campaigns" > "Q1"
- WHEN she sends GET /api/dashboards/by-path/marketing/campaigns/q1
- THEN the response MUST return the "Q1" dashboard object with computed path `/marketing/campaigns/q1` and breadcrumbs array

#### Scenario: Path not found returns 404

- GIVEN user "alice" has dashboard tree "Marketing" > "Campaigns" but no "Q2"
- WHEN she sends GET /api/dashboards/by-path/marketing/campaigns/q2
- THEN the system MUST return HTTP 404 with `{error: "Dashboard not found at path"}`

#### Scenario: User cannot access other user's dashboard via path

- GIVEN user "alice" has dashboard "Marketing" (slug `marketing`) and user "bob" has a different dashboard with the same slug
- WHEN alice sends GET /api/dashboards/by-path/marketing
- THEN the response MUST return only alice's "Marketing" dashboard
- AND bob's dashboard MUST NOT be accessible to alice

#### Scenario: Path is case-insensitive

- GIVEN user "alice" has dashboard with `slug = "marketing"`
- WHEN she sends GET /api/dashboards/by-path/MARKETING
- THEN the system MUST resolve to the dashboard (slugs are stored lowercase, comparison must be case-insensitive or stored-case-matching)

#### Scenario: Trailing slash is optional

- GIVEN user "alice" has dashboard at path `/marketing/campaigns/q1`
- WHEN she sends GET /api/dashboards/by-path/marketing/campaigns/q1/ (with trailing slash)
- THEN the system MUST resolve to the dashboard (trailing slash must be ignored or normalized)

### Requirement: REQ-DASH-028 Cycle prevention and depth validation

The system MUST prevent setting a dashboard's parent to any of its own descendants (cycle prevention) and MUST enforce a maximum tree depth of 5 levels (root + 4 descendants).

#### Scenario: Cycle detection on parent update

- GIVEN user "alice" has dashboard tree "A" > "B" > "C"
- WHEN she sends PUT /api/dashboard/a-id with body `{"parentUuid": "uuid-c"}`
- THEN the system MUST return HTTP 400 with `{error: "Setting this parent would create a cycle"}`
- AND the dashboard MUST NOT be updated

#### Scenario: Self-parenting is rejected

- GIVEN dashboard "Marketing" with UUID `uuid-marketing`
- WHEN user "alice" sends PUT /api/dashboard/marketing-id with body `{"parentUuid": "uuid-marketing"}`
- THEN the system MUST return HTTP 400
- AND the dashboard MUST NOT be updated (cannot be its own parent)

#### Scenario: Max depth exceeded on create

- GIVEN user "alice" has a 5-level tree: A > B > C > D > E (depth = 5)
- WHEN she sends POST /api/dashboard with body `{"name": "F", "parentUuid": "uuid-e"}` (attempting to add a 6th level)
- THEN the system MUST return HTTP 400 with `{error: "Cannot exceed maximum tree depth of 5 levels"}`
- AND no dashboard MUST be created

#### Scenario: Max depth exceeded on parent update

- GIVEN user "alice" has two trees: A > B > C > D (4 levels) and X > Y > Z (3 levels)
- WHEN she sends PUT /api/dashboard/x-id with body `{"parentUuid": "uuid-d"}` (attempting to nest X > Y > Z under the 4-level tree, creating 7 levels total)
- THEN the system MUST return HTTP 400 with `{error: "Cannot exceed maximum tree depth of 5 levels"}`
- AND the parent MUST NOT be updated

#### Scenario: Exactly 5 levels is allowed

- GIVEN user "alice" creates a 5-level tree: A > B > C > D > E (depth = 5)
- WHEN she sends POST /api/dashboard with body `{"name": "NewRoot"}`
- THEN the system MUST allow creating the new root dashboard
- AND multiple independent 5-level trees MAY coexist

### Requirement: REQ-DASH-029 Sibling ordering

Dashboards sharing the same parent MUST be ordered by a `sortOrder INT` column. Ties in `sortOrder` MUST be broken alphabetically by `name`. Ordering MUST be reflected in all tree and list responses.

#### Scenario: Default sort order on create

- GIVEN user "alice" creates dashboard "Marketing" without specifying `sortOrder`
- WHEN the dashboard is created
- THEN `sortOrder` MUST default to 0

#### Scenario: Custom sort order on create

- GIVEN user "alice"
- WHEN she sends POST /api/dashboard with body `{"name": "Marketing", "sortOrder": 100}`
- THEN the dashboard MUST be created with `sortOrder = 100`

#### Scenario: Sort order respected in tree

- GIVEN user "alice" has three root dashboards with `sortOrder = 20, 5, 15` respectively
- WHEN she sends GET /api/dashboards/tree
- THEN the `children` array MUST be ordered as: sortOrder 5, 15, 20

#### Scenario: Tie-breaking by name

- GIVEN user "alice" has two sibling dashboards both with `sortOrder = 0`, named "Zebra" and "Alice"
- WHEN she sends GET /api/dashboards/tree
- THEN the `children` array MUST be ordered as: "Alice" then "Zebra" (alphabetically)

#### Scenario: Update sort order via PUT

- GIVEN user "alice" has dashboard with `sortOrder = 10`
- WHEN she sends PUT /api/dashboard/{id} with body `{"sortOrder": 50}`
- THEN the dashboard MUST be updated to `sortOrder = 50`
- AND tree responses MUST reflect the new order

### Requirement: REQ-DASH-030 Cascade deletion with guard

Deleting a dashboard with children MUST require an explicit `?cascade=true` query parameter. Without it, the system MUST return HTTP 409 with the count of children, preventing accidental loss of subtrees.

#### Scenario: Delete parent without cascade returns 409

- GIVEN user "alice" has dashboard "Marketing" with 3 child dashboards
- WHEN she sends DELETE /api/dashboard/marketing-id (without `?cascade=true`)
- THEN the system MUST return HTTP 409 with `{error: "Dashboard has 3 children. Use ?cascade=true to delete the subtree."}`
- AND the dashboard MUST NOT be deleted

#### Scenario: Delete parent with cascade deletes subtree

- GIVEN user "alice" has dashboard "Marketing" > "Campaigns" > "Q1" (3 total)
- WHEN she sends DELETE /api/dashboard/marketing-id?cascade=true
- THEN the system MUST delete all 3 dashboards
- AND all associated placements MUST be cascade-deleted per REQ-DASH-005
- AND the response MUST return HTTP 200

#### Scenario: Delete childless dashboard has no guard

- GIVEN user "alice" has a root dashboard with no children
- WHEN she sends DELETE /api/dashboard/{id} (with or without `?cascade=true`)
- THEN the system MUST delete the dashboard (no cascade guard needed)
- AND the response MUST return HTTP 200

#### Scenario: Cascade parameter is case-insensitive

- GIVEN user "alice" has a dashboard with children
- WHEN she sends DELETE /api/dashboard/{id}?cascade=TRUE or ?cascade=Cascade
- THEN the system MUST interpret it as true and delete the subtree

#### Scenario: User cannot delete another user's dashboard subtree

- GIVEN user "alice" has a dashboard tree
- WHEN user "bob" sends DELETE /api/dashboard/alice-dashboard-id?cascade=true
- THEN the system MUST return HTTP 403 (ownership check fails)
- AND alice's dashboards MUST NOT be deleted

### Requirement: REQ-DASH-031 Publication-state schema

The system MUST track dashboard publication state via three new database columns: `publication_status` (string enum), `publish_at` (nullable datetime), and `published_at` (nullable datetime). These columns enable the draft → published → scheduled workflow on top of the existing `oc_launchpad_dashboards` table without breaking pre-existing rows.

#### Scenario: Schema addition and migration backfill

- GIVEN a LaunchPad instance with existing dashboards before the publication-state migration
- WHEN migration `Version001011Date20260502130000` is applied
- THEN the schema MUST add three columns to `oc_launchpad_dashboards`:
  - `publication_status VARCHAR(20) NOT NULL DEFAULT 'published'`
  - `publish_at DATETIME NULL`
  - `published_at DATETIME NULL`
- AND all existing dashboard rows MUST acquire `publication_status = 'published'` automatically via the column default (no explicit UPDATE statement is needed — design D1)
- AND a composite index `launchpad_dash_user_pub` on `(user_id, publication_status)` MUST be created
- NOTE: New dashboards created after the migration default to `'draft'` via application logic in `DashboardFactory::create()`, NOT via the column default. The column default exists only to backfill pre-existing rows safely.

@e2e exclude covered by PublicationColumnsMigrationTest::testExistingDashboardsDefaultToPublishedThroughTheColumnDefault and ::testThePublicationTimestampsAreNullable (phpunit)

#### Scenario: Timestamp formats

- GIVEN a dashboard with `publishAt` or `publishedAt` set
- WHEN the dashboard is serialized to JSON via `Dashboard::jsonSerialize()`
- THEN both timestamps MUST be returned as `Y-m-d H:i:s` strings (the canonical storage format used elsewhere on the entity)
- AND null timestamps MUST be present in the JSON envelope with the value `null`

#### Scenario: Scheduled state requires publishAt

- GIVEN a dashboard with `publicationStatus = 'scheduled'`
- THEN `publishAt` MUST be a non-null timestamp strictly greater than `now()` at the moment of the schedule call
- AND attempting to schedule a dashboard with a past or null `publishAt` MUST raise the canonical `InvalidArgumentException` mapped to HTTP 400

### Requirement: REQ-DASH-032 Publish action

`POST /api/dashboards/{uuid}/publish` MUST make the dashboard's newest version its published version, stamping
`published_at` and `published_by` on that version and clearing any schedule, and MUST be idempotent when the newest
version is already published. It is gated to the owner or a Nextcloud administrator (REQ-PUB-005). The optional
body `{unpublishAt}` sets when the dashboard comes down.

#### Scenario: Publish a draft dashboard

- **GIVEN** alice's dashboard with version 7 published and version 8 the draft
- **WHEN** alice sends `POST /api/dashboards/{uuid}/publish`
- **THEN** `publishedVersion.versionNumber` MUST be 8, `draftVersion` MUST be null and the response MUST be 200

#### Scenario: Only owner or admin can publish

- **GIVEN** alice's dashboard has a draft
- **WHEN** bob (non-owner, non-admin) sends `POST /api/dashboards/{uuid}/publish`
- **THEN** the system MUST return HTTP 403 with `Forbidden: owner or admin only` and the published version MUST not
  change, while an administrator MUST be able to publish it through the same endpoint

#### Scenario: Publish is idempotent

- **GIVEN** version 8 is the newest and published, with `published_at` 14:30
- **WHEN** alice publishes again
- **THEN** the response MUST be 200 and `published_at` MUST stay 14:30

### Requirement: REQ-DASH-033 Unpublish action

The system MUST expose `POST /api/dashboards/{uuid}/unpublish` that returns a dashboard to draft state while preserving `publishedAt` for audit history. Owner-or-admin gated.

#### Scenario: Unpublish a published dashboard

- GIVEN user "alice" has a published dashboard with `publishedAt = '2026-03-20 14:30:00'`
- WHEN alice sends `POST /api/dashboards/{uuid}/unpublish`
- THEN the system MUST set `publicationStatus = 'draft'`
- AND `publishedAt` MUST remain `'2026-03-20 14:30:00'` (preserved for audit)
- AND `publishAt` MUST be cleared to `null`
- AND return HTTP 200 with the updated dashboard

#### Scenario: Unpublish hides dashboard from non-owners

- GIVEN user "alice" had previously published dashboard `D` and bob could see it via `GET /api/dashboards/visible`
- WHEN alice unpublishes `D`
- THEN bob's next `GET /api/dashboards/visible` MUST NOT include `D`
- AND alice MUST still see `D` in her own listing (owner-visibility preserved)

#### Scenario: Unpublish is idempotent

- GIVEN user "alice" has a draft dashboard
- WHEN alice sends `POST /api/dashboards/{uuid}/unpublish` (already draft)
- THEN the system MUST return HTTP 200 with the unchanged dashboard
- AND no state change MUST occur

### Requirement: REQ-DASH-034 Schedule action

`POST /api/dashboards/{uuid}/schedule` MUST schedule the newest version per REQ-PUB-004, refusing a past or
unparseable `publishAt` with 400 `publishAt must be a future timestamp`. A scheduled version whose `publish_at` has
passed MUST count as published on every read (lazy materialisation), with no dependency on a background job for
correctness; `DashboardService::materialiseScheduledDashboards()` MAY flip the rows eagerly.

#### Scenario: Schedule a draft dashboard

- **GIVEN** alice's dashboard with version 7 published and version 8 the draft, at 10:00
- **WHEN** alice sends `POST /api/dashboards/{uuid}/schedule` with `{"publishAt": "2026-04-01T10:00:00Z"}`
- **THEN** `scheduledVersion` MUST read version 8 with that `publishAt`, `publicationStatus` MUST read `scheduled`,
  and the response MUST be 200

#### Scenario: Scheduled dashboard becomes visible when publishAt passes (lazy materialisation)

- **GIVEN** alice scheduled version 8 for 14:30 and it is 14:35
- **WHEN** bob calls `GET /api/dashboards/visible` and opens the dashboard
- **THEN** he MUST get version 8, and the dashboard's `publicationStatus` MUST read `published`, whether or not cron
  has run

#### Scenario: Future-scheduled dashboard hidden from non-owners

- **GIVEN** alice scheduled version 8 of a never-published dashboard for next week
- **WHEN** bob calls `GET /api/dashboards/visible`
- **THEN** bob MUST NOT see the dashboard, and alice MUST see it with `publicationStatus` `scheduled`

#### Scenario: Cannot schedule with past date

- **GIVEN** it is 10:00
- **WHEN** alice schedules for 09:00
- **THEN** the response MUST be 400 with `publishAt must be a future timestamp` and nothing changes

#### Scenario: Cannot schedule with empty / unparseable publishAt

- **GIVEN** any logged-in owner
- **WHEN** they send `{}` or `{"publishAt": "not-a-date"}`
- **THEN** the response MUST be 400 with the same message and nothing changes

#### Scenario: Optional eager materialisation via DashboardService

- **GIVEN** rows whose scheduled version's `publish_at <= now()`
- **WHEN** `DashboardService::materialiseScheduledDashboards()` runs
- **THEN** each MUST get that version as its published version, stamped, and the method MUST return the count
@e2e exclude every read materialises lazily, so no HTTP response shows whether the stored row flipped; pinned by PHPUnit on the service

### Requirement: REQ-DASH-035 Migration backfill to published state

The publication-state migration MUST preserve the visibility of every dashboard that existed before the change. Pre-existing rows MUST default to `published` so users continue to see what they saw immediately before the upgrade.

#### Scenario: Existing dashboards default to published after migration

- GIVEN a LaunchPad instance with N existing dashboards before the migration
- WHEN `Version001011Date20260502130000::changeSchema()` runs
- THEN the `publication_status` column MUST be added with `DEFAULT 'published'`
- AND every existing row MUST acquire `'published'` via the column default — no explicit `UPDATE` statement is required (design D1)
@e2e exclude covered by PublicationColumnsMigrationTest::testExistingDashboardsDefaultToPublishedThroughTheColumnDefault (phpunit): a schema migration is not reachable from a browser; the test runs changeSchema on a table double and asserts the NOT NULL column with default 'published' and the user/status index, and goes red when the default changes

#### Scenario: New dashboards default to draft despite the column default

- GIVEN the migration has run (column default is `'published'`)
- WHEN any user creates a new dashboard via `POST /api/dashboard`
- THEN the new dashboard MUST be persisted with `publicationStatus = 'draft'` because `DashboardFactory::create()` overrides the default before insertion
- AND the dashboard MUST NOT appear in `GET /api/dashboards/visible` for any non-owner non-admin caller until explicitly published

@e2e exclude covered by DashboardFactoryTest::testCreateSetsPublicationStatusToDraft and DashboardServiceSharedResolutionTest::testUnsharedDraftStaysHiddenFromNonOwners (phpunit)

### Requirement: REQ-DASH-036 Draft visibility restrictions

A dashboard in `draft` state MUST be visible only to its owner and to Nextcloud administrators. Draft dashboards MUST NOT appear in any visible-dashboard listing for any other user.

#### Scenario: Draft dashboard hidden from other users

- GIVEN user "alice" has a draft dashboard `D`
- WHEN user "bob" calls `GET /api/dashboards/visible`
- THEN `D` MUST NOT be present in the response

#### Scenario: Draft dashboard visible to owner

- GIVEN user "alice" has a draft dashboard `D`
- WHEN alice calls `GET /api/dashboards/visible`
- THEN `D` MUST be present in the response with `publicationStatus = 'draft'`

#### Scenario: Admin can see draft dashboards of other users

- GIVEN user "alice" has a draft dashboard `D`
- AND "root" is a Nextcloud administrator
- WHEN root calls `GET /api/dashboards/visible`
- THEN `D` MUST be present in the response (admin-override visibility)

### Requirement: REQ-DASH-037 Frontend store mirrors publication state

The Pinia dashboard store MUST track `publicationStatus`, `publishAt`, and `publishedAt` for every dashboard fetched from `/api/dashboards/visible` or `/api/dashboard`. Store actions MUST exist for publish / unpublish / schedule and MUST patch the local copy in place on success so the UI reflects the new state without a full reload.

#### Scenario: Store exposes status constants

- GIVEN the dashboard store module is imported
- THEN it MUST export `STATUS_DRAFT`, `STATUS_PUBLISHED`, and `STATUS_SCHEDULED` constants matching the PHP entity values
@e2e exclude a JavaScript module export with no browser surface; no Vitest asserts the three constants (none in src/**/__tests__), the matching PHP values are pinned by tests/Unit/Db/DashboardTest.php

#### Scenario: Client-side lazy materialisation hint

- GIVEN a scheduled dashboard with `publishAt` in the past relative to the browser clock
- WHEN any caller invokes `dashboardStore.effectivePublicationStatus(dashboard)`
- THEN the method MUST return `'published'` even if the stored `publicationStatus` is still `'scheduled'`
- NOTE: This is a UX hint only — the backend remains the source of truth and applies the same materialisation server-side.
@e2e exclude the server already materialises a due scheduled dashboard before the browser reads it, so the client-side hint cannot be told apart in a browser; pinned by src/stores/__tests__/dashboardActions.golden.spec.js (effectivePublicationStatus cases)

#### Scenario: Publish / unpublish / schedule actions patch local state

- GIVEN any dashboard `D` is loaded in the store
- WHEN `dashboardStore.publishDashboard(D.uuid)` resolves successfully
- THEN the local copy in `dashboards[]` (and `activeDashboard` when matching) MUST receive the updated `publicationStatus`, `publishAt`, and `publishedAt` without a separate `loadDashboards()` round-trip

### Requirement: REQ-DASH-046 Admin group-management UI

The admin settings MUST expose a **Group dashboards** tab under the
existing Beheer tab strip that lists every Nextcloud group + the
synthetic `default` sentinel, with per-row create / manage actions
that wrap the existing `multi-scope-dashboards` endpoints (no new
endpoints).

#### Scenario: Admin opens the Group dashboards tab

- GIVEN the user is an administrator
- WHEN they navigate to Settings → LaunchPad → Beheer → Group dashboards
- THEN they MUST see one row per Nextcloud group + a `default` row at the top
- AND each row MUST show the count of group-shared dashboards already configured for that group
- AND each row MUST expose a quick-action menu (View / Create / Manage)

#### Scenario: The create dialog asks for a name first

- GIVEN the user is an administrator on the Group dashboards tab
- WHEN they choose Create on the `default` row
- THEN the create dialog MUST open with its submit disabled until the name has two or more characters
- AND Cancel MUST close it without a request

#### Scenario: Manage lists the group's dashboards

- GIVEN the user is an administrator on the Group dashboards tab
- WHEN they choose Manage on the `default` row
- THEN the manage dialog MUST open with the group's dashboards, or its empty state when there are none

#### Scenario: Admin creates a group-shared dashboard

- GIVEN the user is an administrator on the Group dashboards tab
- WHEN they click "Create" on a group row
- THEN an `NcDialog` MUST open with fields (name, icon, layout template selector, default flag)
- AND submitting the form MUST POST to `/api/dashboards/group/{groupId}` per `multi-scope-dashboards` REQ-DASH-014
- AND the new dashboard MUST appear in the group row's count + the manage list

#### Scenario: Admin deletes the last dashboard in a group

- GIVEN the user is an administrator
- AND a group has exactly one group-shared dashboard
- WHEN the admin clicks "Delete" on that dashboard
- THEN the backend MUST return HTTP 400 (last-in-group guard per `multi-scope-dashboards`)
- AND the UI MUST surface a toast explaining the guard
- AND the dashboard MUST remain visible to members

#### Scenario: Non-admin cannot open the tab

- GIVEN the user is NOT an administrator
- WHEN they attempt to navigate to Settings → LaunchPad → Beheer → Group dashboards
- THEN the tab MUST NOT be rendered (UI gate)
- AND any direct call to the underlying admin endpoints MUST return HTTP 403 (server gate, already enforced by `multi-scope-dashboards`)

### Requirement: Dashboards with a parent nest in the switcher (REQ-TREEUI-001)

When at least one visible dashboard has a parent, the switcher MUST show it nested under that parent with an expand control. When none has a parent it MUST render as it does today.

#### Scenario: Nested onboarding pages

- **GIVEN** the group dashboard "HR" has the children "Onboarding" and "Vacation rules"
- **WHEN** Sanne opens the dashboard switcher
- **THEN** "HR" shows an expand control and, expanded, lists "Onboarding" and "Vacation rules" indented under it

#### Scenario: No parents

- **GIVEN** no dashboard has a parent
- **WHEN** Pieter opens the switcher
- **THEN** the list is the flat grouped list it was before

### Requirement: A child page shows where it sits (REQ-TREEUI-002)

A dashboard with a parent MUST show a breadcrumb of its ancestors above the grid, taken from the server, and MUST NOT show the name of an ancestor the viewer may not see.

#### Scenario: Breadcrumb

- **GIVEN** Sanne opens "Onboarding" under "HR"
- **WHEN** the page renders
- **THEN** a navigation landmark reads "HR / Onboarding" with "HR" as a link

### Requirement: A parent is chosen in the form and validated (REQ-TREEUI-003)

The create and rename dialogs MUST offer a "Parent dashboard" select and a slug field, and MUST show the service message when the parent would create a cycle or the slug is already used among siblings.

Under the select the Details tab MUST show the hint drawn on board LpDashboardSettings: "This builds a tree of dashboards under Dashboards in the More menu" (nl "Zo ontstaat een boom van dashboards onder Dashboards in het menu Meer"). LaunchPad has no side bar (runtime-shell REQ-SHELL-009), so no copy may say the tree appears in one.

#### Scenario: The hint names where the tree appears

- **GIVEN** Sanne opens the settings of "Onboarding"
- **WHEN** the Details tab shows the "Parent dashboard" select
- **THEN** the hint under it says the tree appears under Dashboards in the More menu, and nothing on the tab mentions a side bar

#### Scenario: Cycle refused

- **GIVEN** "HR" is the parent of "Onboarding"
- **WHEN** Sanne sets the parent of "HR" to "Onboarding"
- **THEN** the dialog shows the cycle message and nothing is saved

### Requirement: A person can hide a widget for themselves (REQ-PERSUI-001)

In view mode every widget that is not compulsory MUST offer "Hide for me" in its menu. Hiding MUST save the personal layer and reload the dashboard, and MUST NOT change what any other person sees.

#### Scenario: Hide one widget

- **GIVEN** Pieter views the shared dashboard "Team" that shows a weather widget he never uses
- **WHEN** he chooses "Hide for me" on the weather widget
- **THEN** the widget is gone for Pieter, and Sanne still sees it on the same dashboard

#### Scenario: Compulsory widget

- **GIVEN** the administrator marked the "Safety notice" widget compulsory
- **WHEN** Pieter opens its menu
- **THEN** no "Hide for me" item is offered
@e2e exclude no endpoint marks a placement on a shared dashboard compulsory: isCompulsory is carried only by admin-template import (lib/Service/PlacementPayloadHydrator.php:105) and role layout defaults; the menu is pinned by src/components/__tests__/WidgetWrapper.hide.spec.js and the server refusal by tests/Unit/Controller/PersonalLayerApiControllerAccessTest.php

### Requirement: A person can bring hidden widgets back (REQ-PERSUI-002)

A "Hidden (n)" control MUST list the widgets the person hid, each with "Show again", and MUST be absent when nothing is hidden. "Reset my view" MUST delete the whole layer after confirmation.

#### Scenario: Show one again

- **GIVEN** Pieter hid two widgets
- **WHEN** he opens "Hidden (2)" and chooses "Show again" on one
- **THEN** that widget returns and the control now reads "Hidden (1)"

#### Scenario: Reset

- **GIVEN** Pieter hid two widgets and moved a third
- **WHEN** he confirms "Reset my view"
- **THEN** all three return to the shared layout

### Requirement: A manager can publish, unpublish and schedule a dashboard (REQ-SCHEDUI-001)

The owner of a dashboard, or an administrator, MUST find publication in the dashboard settings on their own
"Publication" tab (board `launchpad/LpPublication`), and nowhere else: the "Meer" menu and the dashboard row menu MUST
NOT offer Publish, Take offline or Schedule, and the Sharing tab MUST NOT carry a schedule of its own. The tab MUST
show the card Published (the version, by whom, live since, with View and Take offline, or "Nothing published" and who
sees it), the card Draft (the version, by whom, what changed since the published version, with Publish now and
Schedule, or that the published version is the newest), and Schedule publication with Goes live on, Comes down on and
Save schedule. With a schedule set it MUST show Scheduled with the moment, Publish now, Change schedule and Cancel
schedule. It MUST show the server's message in the tab when a time is in the past. An administrator MUST get
"Settings" in the Meer menu on a dashboard they do not own, with Details, Publication and Versions.

#### Scenario: Schedule go-live

- **GIVEN** Sanne manages the dashboard "Open day" with a draft
- **WHEN** she opens Settings, tab Publication, and schedules it to go live tomorrow at 09:00
- **THEN** the tab reads Scheduled with that moment, and colleagues see the previous published version until then

#### Scenario: Past time refused

- **GIVEN** Sanne opens the Publication tab
- **WHEN** she enters a go-live time in the past and saves the schedule
- **THEN** the tab shows the refusal and nothing changes

#### Scenario: Publish and unpublish from the settings

- **GIVEN** Sanne's dashboard "Open day" has a draft and nothing published
- **WHEN** she chooses Publish now, then Take offline
- **THEN** the card Published first names the draft's version as live, then reads Nothing published, and the Meer
  menu offers neither action

### Requirement: A dashboard can come down at a set time (REQ-SCHEDUI-002)

A dashboard MAY carry `unpublishAt`. Once that time has passed, the dashboard MUST be treated as unpublished when read, and `unpublishAt` MUST NOT be earlier than `publishAt`.

#### Scenario: Take-down passes

- **GIVEN** the dashboard "Open day" is published with a take-down time of yesterday
- **WHEN** a colleague lists dashboards
- **THEN** "Open day" is not among the published dashboards

### Requirement: REQ-DASH-014 Group-shared dashboard CRUD is admin-only and declared as such

The group-shared dashboard endpoints `updateGroup`, `deleteGroup` and `setGroupDefault` MUST be reachable only by Nextcloud global administrators, AND this restriction MUST be declared via the
`#[AuthorizedAdminSetting]` PHP attribute rather than via an in-body
`isAdmin()` check layered on a `#[NoAdminRequired]` attribute. The
attribute-level declaration is enforced by Nextcloud's own middleware
before the controller method body runs, and is the mechanically
verifiable form per ADR-005's auth-attribute contract.

`createGroup` is the exception (Ruben, 21 Nov 2026): an Editor may create a group dashboard for a group they belong to, so it carries `#[NoAdminRequired]` and checks `GroupDashboardCreation::allows()` before it reads the body.

#### Scenario: Non-admin cannot create a group-shared dashboard (group-shared dashboard CRUD is admin-only and declared as such)

- **GIVEN** an authenticated user "bob" who is not an administrator and has
  no LaunchPad Admin or Editor role
- **WHEN** bob sends `POST /api/dashboards/group/{groupId}`
- **THEN** the controller MUST reject the request with HTTP 403 before it
  reads the body or creates anything (REQ-DASH-014)
- **AND** no dashboard MUST be created

@e2e exclude covered by DashboardApiControllerGroupSharedTest::testCreateGroupReturns403WhenTheCallerMayNotCreateForTheGroup (phpunit)

#### Scenario: Non-admin cannot update, delete, or set-default a group-shared dashboard

- **GIVEN** an authenticated non-admin user "bob"
- **WHEN** bob sends `PUT /api/dashboards/group/{groupId}/{uuid}`,
  `DELETE /api/dashboards/group/{groupId}/{uuid}`, or
  `POST /api/dashboards/group/{groupId}/default`
- **THEN** each request MUST be rejected with HTTP 403 by the framework
  attribute check
- **AND** no mutation MUST occur

#### Scenario: Admin can perform all four group-shared operations

- **GIVEN** an authenticated Nextcloud global admin
- **WHEN** the admin calls `createGroup`, `updateGroup`, `deleteGroup`, or
  `setGroupDefault`
- **THEN** each call MUST succeed exactly as it did before this change
- **AND** the response payloads MUST be unchanged

#### Scenario: Controller method carries the correct attribute

- **GIVEN** `lib/Controller/DashboardApiController.php`
- **WHEN** `createGroup()`, `updateGroup()`, `deleteGroup()`, and
  `setGroupDefault()` are inspected
- **THEN** each MUST carry `#[AuthorizedAdminSetting(Application::APP_ID)]`
- **AND** none MUST carry `#[NoAdminRequired]`
@e2e exclude a source-attribute check, not behaviour; pinned by tests/Unit/Controller/DashboardApiControllerGroupSharedTest.php::testGroupEndpointsCarryAuthorizedAdminSettingAttribute

### Requirement: Each dashboard can have its own look (REQ-THM-001)

A person with full permission on a dashboard MUST be able to set an accent colour, a background colour and a background image from LaunchPad's uploaded resources, in the block "Own look" ("Eigen uitstraling") of the dashboard settings' Details tab (board LpDashboardSettings); there is no separate Look tab. The look MUST apply to that dashboard's region only; the Nextcloud header, the organisation navigation and other dashboards MUST keep the instance theme. A dashboard without a look MUST follow the theme.

#### Scenario: A green team dashboard

- **GIVEN** Ella has full permission on "Team Groen"
- **WHEN** she opens the dashboard settings, tab Details, and in Own look sets the accent to `#1f5c3a` and a background image, and saves
- **THEN** "Team Groen" shows the green accent and the image
- **AND** her dashboard "Mijn werkplek" and the Nextcloud header look as before

### Requirement: A look must stay readable (REQ-THM-002)

Text on a dashboard with its own background MUST use black or white, whichever contrasts more with the background. The server MUST refuse an accent whose contrast against the background is below 3:1 and return the measured ratio. The editor MUST show the same check while choosing.

#### Scenario: Pale accent on white refused

- **GIVEN** "Team Groen" has no background colour of its own and the instance background is white
- **WHEN** Ella sets the accent to `#f5f5dc` and saves
- **THEN** saving fails with "Buttons in this colour are hard to see (contrast 1.1 to 1, needs 3 to 1)"

#### Scenario: Dark background gets light text

- **GIVEN** Ella sets the background colour of "Team Groen" to `#12301f`
- **WHEN** Pieter opens "Team Groen"
- **THEN** text drawn on the dashboard background is white

### Requirement: Administrators add custom CSS, cleaned and scoped (REQ-THM-003)

Administrators MUST be able to add CSS for all of LaunchPad and for one dashboard. The server MUST store only a cleaned version: no `@import`, no addresses to other sites, no `expression(`, `behavior`, `-moz-binding` or `javascript:`, every selector scoped to LaunchPad (or to that dashboard), at most 20 KB. The admin MUST see what was dropped. Non-administrators MUST NOT be able to set custom CSS.

#### Scenario: Import dropped

- **GIVEN** Noor is an administrator
- **WHEN** she saves global CSS `@import url(https://evil.example/x.css); .tile-widget__title { font-weight: 700; }`
- **THEN** the stored CSS keeps only the scoped `.tile-widget__title` rule
- **AND** the admin section says "Removed: @import"

#### Scenario: Non-administrator refused

- **GIVEN** Ella has full permission on "Team Groen" but is not an administrator
- **WHEN** a client sends her update of "Team Groen" with a `customCss` value
- **THEN** the response is 403 and no CSS is stored

#### Scenario: CSS cannot reach outside LaunchPad

- **GIVEN** Noor saves the CSS `body { display: none; }` for the dashboard "Team Groen"
- **WHEN** Pieter opens Nextcloud Files
- **THEN** Files looks as always, because the stored rule is scoped to the "Team Groen" dashboard region

### Requirement: REQ-DASH-039 Versions are a tab of the dashboard settings

The saved versions of a dashboard (dashboard-versioning REQ-VERSUI-001..003) MUST be the last tab of the dashboard settings window, after Details, Languages, Sharing, Publication and Exports (board `launchpad/LpVersions`). The tab is offered to the owner and to an administrator, the same people who may manage the publication, and it says so when the dashboard is stored in a way that keeps no versions. There is no separate version history window and no Versions item in More.

#### Scenario: The Versions tab lists the saved versions
- GIVEN the owner in edit mode
- WHEN they open Dashboard settings and choose Versions
- THEN the tab MUST list the dashboard's versions newest first, with "Save this version now" and a restore per version

@e2e openspec/specs/dashboards/spec.md#req-dash-039

### Requirement: The Details tab shows the instance theme, read-only (REQ-THM-004)

The Details tab SHALL show, under "Display" ("Weergave"), the field "Theme" ("Thema") with the name of the theme the
instance uses (Nextcloud's theming name, or the active thematiq theme when thematiq sets one), read-only, with the line
that the theme is the same for every dashboard and that this dashboard's own colours are set under Own look. The tab
SHALL NOT offer a choice of theme and SHALL NOT offer a layout preset ("Indeling van dit dashboard"); the dashboard's
layout is its column choice in the edit bar (REQ-EDIT-001) and where its widgets stand.

#### Scenario: The theme of Zuiddrecht

- **GIVEN** the instance uses the theme "Huisstijl Zuiddrecht"
- **WHEN** Pieter opens the Details tab of a dashboard he owns
- **THEN** Thema reads "Huisstijl Zuiddrecht" and cannot be changed
- **AND** the tab has no layout field

#### Scenario: The own look stays a choice

- **GIVEN** the same Details tab
- **WHEN** Pieter sets an accent colour under Own look and saves
- **THEN** the dashboard takes the accent, and Thema still reads "Huisstijl Zuiddrecht"

### Requirement: A colour field shows its picker beside its input (REQ-THM-005)

Every colour field in Launchpad, the accent and background colour of Own look (board LpDashboardSettings) among them,
SHALL show its labelled input and its colour picker on one row, the picker showing the current colour beside the input;
they SHALL NOT wrap at the width of the dialog they are in. Under 480 px they MAY stack. In Own look, as the board draws it,
the block is an inset card, each colour field has its label above it and its swatch left of the hex field, and the accent,
the background colour and the background image stand side by side.

#### Scenario: The accent field

- **GIVEN** the owner opens the dashboard settings, tab Details, at 1440 px
- **WHEN** Own look renders
- **THEN** the accent colour's input and its picker stand on one row, and so do the background colour's

### Requirement: The background image is a labelled upload with a preview (REQ-THM-006)

Own look SHALL offer the dashboard's background image as "Background image" (nl "Achtergrondafbeelding") with the hint
"Shown behind this dashboard; leave empty to follow the theme", a styled upload button in the app's language instead of
the browser's bare file input, and, once an image is set, a small preview with a Remove action. Removing it SHALL make
the dashboard follow the theme again. Every image upload in Launchpad SHALL follow this pattern.

#### Scenario: Set and remove a background image

- **GIVEN** the owner in Own look
- **WHEN** they upload an image with the upload button and save
- **THEN** a preview of the image shows beside Remove, and the dashboard shows it as its background
- **AND** after Remove and save, the dashboard follows the theme

### Requirement: The header says what dashboard this is and what the reader may do (REQ-DPD-001)

The title widget's subline in description mode (dashboard-title-widget REQ-TTL-005) SHALL show one line under the
dashboard title: the dashboard's description when it has one, then the kind of dashboard with its icon
("Persoonlijk dashboard", "Groepsdashboard van {group}", "Gedeeld door {person}"), what the reader may do on it
("alleen bekijken", "u mag widgets toevoegen", or nothing extra with full rights), "opent als eerste" when it is the
reader's default, and when it last changed ("bijgewerkt 10:45" today, the weekday within the last week, the date
before that), separated by " · ". The line SHALL be rendered complete in the first paint (first-paint-shell
REQ-FPS-001), so nothing shifts when the page takes over.

#### Scenario: A view-only group dashboard

- **GIVEN** Pieter has view-only rights on the group dashboard Managementinformatie of Bedrijfsvoering, without a
  description, last changed today at 10:45, title widget in description mode
- **WHEN** he opens it
- **THEN** the subline reads "Groepsdashboard van Bedrijfsvoering · alleen bekijken · bijgewerkt 10:45"

#### Scenario: Pieter's own default dashboard

- **GIVEN** Mijn werkplek is Pieter's personal default dashboard with its title widget in description mode
- **WHEN** he opens it
- **THEN** the subline reads "Persoonlijk dashboard · opent als eerste" followed by when it last changed

### Requirement: A dashboard can have a period that its figures follow (REQ-DPD-002)

A widget whose data source is a register query MAY name the date field of its records in `content.source.periodField`.
When at least one widget on a dashboard names one, the header SHALL show a period choice: This month, Quarter, Year
(nl Deze maand, Kwartaal, Jaar), This month first. The chosen period SHALL be added to the query of every widget that
names a period field, as that field between the period's start and now, and SHALL be kept in the address
(`?period=month|quarter|year`) so a copied link opens with the same period. A widget without a period field SHALL
ignore the period, and its card SHALL NOT claim to follow it. The period SHALL work alongside the cross-widget filter
(cross-widget-filter) and SHALL be read-only: choosing it never changes the stored dashboard.

#### Scenario: Pieter looks at the quarter

- **GIVEN** Managementinformatie with "Zaken per status" whose source names `periodField: "startDate"`, and a Power BI embed
- **WHEN** Pieter chooses Kwartaal
- **THEN** "Zaken per status" counts only cases started this quarter
- **AND** the address carries `period=quarter`
- **AND** the Power BI embed is unchanged

#### Scenario: A dashboard without dated sources

- **GIVEN** a dashboard on which no widget names a period field
- **WHEN** it renders
- **THEN** the header shows no period choice

### Requirement: A reader can download the dashboard (REQ-DPD-003)

This dashboard in the More menu SHALL offer "Download" (nl "Downloaden"), between Duplicate as new dashboard and Set as
default (board LpMore), to everyone who can open the dashboard, also with view-only rights. The page header SHALL NOT
carry a Download button (Ruben's review of 27 Nov 2026, item 8). Download SHALL give the reader the dashboard as a PDF,
rendered as the reader sees it now, with the period and the cross-widget filter applied and the reader's own visibility
rules respected, rendered in the reader's own browser (print styles and the browser's print dialog; decision 24 Nov
2026), not on the server. Nothing SHALL be stored or sent. A widget the renderer cannot draw (an embedded page) SHALL be
named in the PDF with a line that it is not included. The kiosk view and the public view SHALL NOT offer it.

#### Scenario: Pieter downloads the quarter

- **GIVEN** Pieter has view-only rights on Managementinformatie, with Kwartaal chosen
- **WHEN** he opens More and chooses Downloaden under Dit dashboard
- **THEN** his browser saves a PDF of Managementinformatie with the quarter's figures
- **AND** no scheduled export or run is created

#### Scenario: The embedded report

- **GIVEN** the dashboard holds the Power BI embed "Rapport Sociaal domein"
- **WHEN** Pieter downloads it
- **THEN** the PDF names "Rapport Sociaal domein" with a line that embedded pages are not included

#### Scenario: No Download in the header

- **GIVEN** a member on any dashboard
- **WHEN** the page renders
- **THEN** the header MUST NOT show a Download button, and This dashboard in More MUST list Download

### Requirement: The edit bar holds a draft (REQ-EDIT-001)

While a dashboard is in edit mode, a bar MUST run across the top of the dashboard (board `launchpad/LpEdit`), as a
toolbar named "Edit dashboard". It MUST say which dashboard is being edited and MUST hold, in this order:

- the draft pill: "Draft · n changes" (nl "Concept · n wijzigingen") with the number of changed things (each added,
  removed, moved or resized, or reconfigured widget once, a changed column count once), or "No changes";
- **Columns** 6, 8 and 12, a group of toggle buttons (`aria-pressed`) with the current count pressed; choosing one
  changes the draft, and the server MUST refuse any other count with 400 at Save;
- **Add widget**, which opens the widget picker;
- **Dashboard settings** (`aria-haspopup="dialog"`), for the owner and whoever may manage the publication; the window
  has its own Save and is not part of the draft;
- **Cancel** and **Save** (nl Annuleren, Opslaan). Save MUST be disabled while there are no changes.

While edit mode lasts, every change to the dashboard's widgets and columns MUST change only the draft: no widget or
dashboard request MUST be sent until Save. The bar MUST NOT say that changes are saved straight away. While the bar is
shown, the page's More menu docks at its end, so the floating menu never covers Save.

#### Scenario: Edit mode shows the draft bar

- **GIVEN** the owner of a dashboard
- **WHEN** they choose More, then Edit
- **THEN** the edit bar MUST show the dashboard's name, "No changes", Columns 6, 8 and 12, Add widget, Dashboard
  settings, Cancel and a disabled Save
- **AND** it MUST NOT show Done or a line that changes are saved straight away

#### Scenario: A move is a draft change

- **GIVEN** the owner in edit mode
- **WHEN** they move a widget to another cell
- **THEN** the pill MUST read "Draft · 1 change", Save MUST be enabled, and no request to store the widget MUST have
  been sent

#### Scenario: Columns change the draft

- **GIVEN** the owner in edit mode on a dashboard with 12 columns
- **WHEN** they choose 8
- **THEN** the grid MUST show 8 columns and 8 MUST be pressed, and the dashboard MUST still store 12 until Save

### Requirement: Save stores the whole draft at once (REQ-EDIT-002)

Save MUST send the draft in one request (`PUT /api/dashboard/{id}` with `gridColumns` and the full `placements` list,
or the group dashboard's equivalent) and leave edit mode when it succeeds. The server MUST check every change against
the person's permission on the dashboard before writing anything, MUST store all changes in one transaction, and MUST
store nothing when one change is refused (403) or fails. A refused or failed save MUST keep the person in edit mode with
the draft intact and say why. When another person changed a widget of the draft after the draft began, the server MUST
answer 409 naming those widgets, and the page MUST let the person keep their version or take the other one per widget;
nothing MUST be replaced silently.

#### Scenario: Save stores and leaves edit mode

- **GIVEN** the owner moved one widget and added the clock widget in edit mode
- **WHEN** they choose Save
- **THEN** one save request MUST be sent, edit mode MUST end, and after a reload the widget MUST be in its new cell and
  the clock MUST be on the dashboard

#### Scenario: A refused change stores nothing

- **GIVEN** a member with add-only permission removed a compulsory widget and added a text widget
- **WHEN** they choose Save
- **THEN** the server MUST answer 403, neither change MUST be stored, and the member MUST stay in edit mode with the
  draft

@e2e exclude covered by DraftSaveServiceTest::testARefusedRemovalStoresNothing and DashboardApiControllerUpdateAccessTest::testARefusedOrConflictingDraftAnswers403Or409 (phpunit), src/stores/__tests__/dashboard.draft.spec.js 'keeps the draft when the save is refused or a colleague was first' (vitest)

### Requirement: Leaving with unsaved changes asks first (REQ-EDIT-003)

When the person leaves edit mode or the dashboard while the draft has changes, by any way other than Save or Cancel
(choosing another dashboard, following a link, Escape on the edit bar), the page MUST ask "Save changes?" (nl
"Wijzigingen opslaan?") with Don't save, Keep editing and Save (nl Niet opslaan, Verder bewerken, Opslaan), drawn under
the edit bar (board LpEdit). Don't save MUST drop the draft and go on, Keep editing MUST stay, Save MUST store as in
REQ-EDIT-002 and then go on. A reload or closing the tab with changes MUST trigger the browser's leave warning.

#### Scenario: Switching dashboards with changes

- **GIVEN** the owner moved a widget in edit mode
- **WHEN** they open More and choose another dashboard
- **THEN** "Save changes?" MUST open with Don't save, Keep editing and Save
- **AND** Don't save MUST open the other dashboard with the move not stored

#### Scenario: A reload with changes warns

- **GIVEN** the owner changed the column count in edit mode, so the pill reads "Draft · 1 change"
- **WHEN** they reload the page
- **THEN** the browser's leave warning MUST be shown

### Requirement: Cancel discards the draft (REQ-EDIT-004)

Cancel MUST leave edit mode without storing anything. With changes in the draft it MUST first ask "Discard changes?"
with Discard and Keep editing; without changes it MUST leave at once. After Cancel the dashboard MUST show exactly what
was stored before edit mode began.

#### Scenario: Cancel brings the old layout back

- **GIVEN** the owner removed a widget in edit mode
- **WHEN** they choose Cancel and then Discard
- **THEN** edit mode MUST end, the widget MUST be back in its cell, and no request to remove it MUST have been sent

#### Scenario: Cancel without changes leaves at once

- **GIVEN** the owner in edit mode with no changes
- **WHEN** they choose Cancel
- **THEN** edit mode MUST end at once, with no question asked

### Requirement: Exactly one version of a dashboard is published (REQ-PUB-001)

A dashboard MUST point at at most one published version (`published_version_id`) and at most one scheduled version
(`scheduled_version_id`), both rows of its own versions. The version that is live carries `published_at`,
`published_by` and an optional `unpublish_at`; the scheduled version carries `publish_at`. Every Save of edit mode
or of the dashboard settings writes a version (dashboard-versioning REQ-VERS-010); the newest version is the draft
whenever it is not the published version. `publicationStatus` in the dashboard payload is derived: `published` while
the published version is live, `scheduled` while a scheduled version waits, otherwise `draft`; the payload also
carries `publishedVersion`, `draftVersion`, `scheduledVersion`, `unpublishAt`, `hasDraft` and `canPublish`.

#### Scenario: A save makes a draft, not a publication

- **GIVEN** Femke's group dashboard "Intranet Zuiddrecht" has version 14 published
- **WHEN** Pieter moves a widget in edit mode and chooses Save
- **THEN** version 15 MUST be written, `publishedVersion` MUST still be 14, `draftVersion` MUST be 15 and `hasDraft`
  MUST be true

#### Scenario: Publishing points at the draft

- **GIVEN** the same dashboard with version 14 published and version 15 the draft
- **WHEN** Femke sends `POST /api/dashboards/{uuid}/publish`
- **THEN** `published_version_id` MUST be 15 with `published_at` now and `published_by` Femke, `draftVersion` MUST be
  null, and version 14 MUST stay in the list as history

#### Scenario: Only one scheduled version

- **GIVEN** version 15 is scheduled for Monday 08:00
- **WHEN** Pieter saves again (version 16) and Femke schedules for Tuesday 08:00
- **THEN** `scheduled_version_id` MUST be 16 with Tuesday's `publish_at`, and version 15 MUST carry no `publish_at`

@e2e exclude an invariant of the stored pointers, not visible on a page; pinned by PHPUnit on DashboardPublicationService

### Requirement: A dashboard nobody else can see publishes on Save (REQ-PUB-002)

When a dashboard has no readers besides the people who may change it (no share, no public link, no kiosk link, no
embed token, no group audience, not a template, no child dashboard), a Save MUST publish the new version at once and
no draft bar MUST be shown. The first share, public link, kiosk link, embed token or group audience MUST switch the
dashboard to the draft flow, with the version of that moment published.

#### Scenario: A private personal dashboard

- **GIVEN** Sanne's personal dashboard "Mijn week", shared with nobody
- **WHEN** she saves edit mode
- **THEN** the new version MUST be the published version and the page MUST show no draft bar


#### Scenario: The first share starts the draft flow

- **GIVEN** the same dashboard, version 3 published on save
- **WHEN** Sanne shares it with Jan and then saves a change (version 4)
- **THEN** Jan MUST see version 3, Sanne MUST see version 4 with the draft bar, and the bar MUST offer Publish now


### Requirement: REQ-PUB-002a The embed subjects are read once, not per page render

Whether an embed token names a dashboard (REQ-PUB-002) SHALL be answered from a list of the dashboards the embed
tokens name, kept in the distributed cache for at most five minutes, instead of reading every embed token on each page
render. Every create, update, revoke or delete of an embed token through LaunchPad SHALL drop the kept list, so the
next render reads the tokens again. When the token store cannot be read nothing SHALL be kept.

#### Scenario: A page render does not read the embed tokens again

- **GIVEN** Sanne's personal board "Mijn week" without readers, and the embed subjects were read by an earlier render
- **WHEN** she opens the page again within five minutes
- **THEN** the render MUST answer REQ-PUB-002 without reading the embed tokens through OpenRegister

@e2e exclude covered by DashboardAudienceTest::testTheEmbedSubjectsAreReadOnce (phpunit)

#### Scenario: A new embed token counts at once

- **GIVEN** the same board and a kept list that does not name it
- **WHEN** an administrator creates an embed token for "Mijn week" and Sanne then saves a change
- **THEN** the board MUST have readers and the change MUST go to the draft flow

@e2e exclude covered by EmbedObjectStoreTest::testATokenWriteDropsTheKeptSubjects, DashboardAudienceTest::testTheEmbedSubjectsAreReadOnce and DashboardPublicationServiceTest::testASaveWithoutReadersPublishes (phpunit)

### Requirement: Readers always get the published version (REQ-PUB-003)

Every reader who may not change the dashboard, and every unattended reader (the start page, kiosk mode, a public
share, an embed, a template copy taking its source), MUST receive the published version's snapshot: its placements,
columns, look and language variants. A dashboard without a published version MUST be absent for them (not listed,
404 or the share's "not available" state), whatever its draft holds. People who may change the dashboard MUST
receive the working copy. One reader function, `PlacementReader::forViewer()`, MUST make this choice; no reader route
MUST read the placement table directly.

#### Scenario: Colleague keeps the published layout

- **GIVEN** "Intranet Zuiddrecht" with version 14 published and a draft 15 that removed the widget Verjaardagen
- **WHEN** Jan, who may only view, opens the dashboard
- **THEN** he MUST see Verjaardagen, as in version 14

#### Scenario: Kiosk, share and embed

- **GIVEN** the same dashboard with a kiosk link, a public share and an embed token on its Nieuws widget
- **WHEN** the kiosk screen, the public link and the embed load
- **THEN** each MUST render version 14; after Femke publishes 15, each MUST render 15 on its next load

#### Scenario: Nothing published, nothing to see

- **GIVEN** Sanne's new group dashboard "Open dag 2027" that has never been published
- **WHEN** a group member lists dashboards and opens its link
- **THEN** it MUST not be listed and the link MUST answer 404, while Sanne and administrators open it with the draft bar

@e2e exclude pinned by PHPUnit per reader route in tests/Unit/Service/PlacementReaderTest.php::testNothingPublishedNothingToSee


### Requirement: Publishing can be scheduled on the draft (REQ-PUB-004)

`POST /api/dashboards/{uuid}/schedule` with `{publishAt, unpublishAt?}` MUST make the newest version the scheduled
version with that `publish_at`; `publishAt` MUST be in the future and `unpublishAt`, when given, after it, else 400
with the existing message. `DELETE` on the same route MUST cancel the schedule. When `publish_at` passes, the
scheduled version MUST become the published version on the next read (lazy) or cron run, stamped as a publish. When
the live version's `unpublish_at` passes, the dashboard MUST have no published version until someone publishes again.

#### Scenario: Goes live on Monday

- **GIVEN** Femke schedules draft 15 for Monday 08:00 and it is Sunday
- **WHEN** Jan opens the dashboard on Sunday and again on Monday 08:05
- **THEN** he MUST see version 14 on Sunday and 15 on Monday, and `publishedVersion` MUST then read 15

#### Scenario: Comes down on

- **GIVEN** "Open dag" is published with `unpublishAt` yesterday 17:00
- **WHEN** a colleague lists dashboards today
- **THEN** "Open dag" MUST not be among them, and its owner MUST see the Publication tab reading Nothing published

@e2e exclude needs the clock to pass a take-down time; pinned by PHPUnit on DashboardPublicationService::materialise

#### Scenario: Cancel the schedule

- **GIVEN** draft 15 is scheduled
- **WHEN** Femke chooses Cancel schedule
- **THEN** `scheduledVersion` MUST be null, 15 MUST stay the draft and 14 MUST stay published

### Requirement: Who may publish (REQ-PUB-005)

Publish, Take offline, Schedule, Cancel schedule and Save and publish MUST be allowed to the dashboard's owner and to
a Nextcloud administrator (and, for a group dashboard, to the Editor who created it), checked by
`DashboardPublicationGuard::assertMayPublish()` before any write. A person who may change the dashboard but may not
publish MUST get 403 on these actions and MUST see the draft bar without its buttons, naming who can publish.

#### Scenario: A member saves but cannot publish

- **GIVEN** Pieter may add widgets to "Intranet Zuiddrecht" and is not its owner
- **WHEN** he saves a change and then sends `POST /api/dashboards/{uuid}/publish`
- **THEN** the save MUST succeed as a draft, the publish MUST answer 403, and his bar MUST read "Only Femke de Wit
  or an administrator can publish"

#### Scenario: A group dashboard has no owner to name

- **GIVEN** a group admin may change the group dashboard "Sales" and may not publish it
- **WHEN** the draft bar renders
- **THEN** it MUST read "Only an administrator can publish", since a group dashboard has no owner

@e2e exclude pinned by the DraftBar unit test on a dashboard without an owner

#### Scenario: Save and publish refused as one

- **GIVEN** the same Pieter in edit mode with changes
- **WHEN** he sends `PUT /api/dashboard/{id}` with `draft: true, publish: true`
- **THEN** the server MUST answer 403 and MUST write neither the version nor the publication

@e2e exclude pinned by PHPUnit on the guarded save (403, nothing written)

### Requirement: The upgrade keeps every dashboard as readers saw it (REQ-PUB-006)

The migration MUST give every dashboard without a version one version from its working copy (note "Saved at
upgrade"), and MUST map the old `publication_status` onto the pointers: `published` makes the newest version the
published version (keeping `published_at` and `unpublish_at`), `scheduled` makes it the scheduled version with the
old `publish_at`, `draft` leaves both pointers empty. The old columns MUST stay until a later migration drops them.
No version, placement or translation MUST be deleted.

#### Scenario: A published dashboard after the upgrade

- **GIVEN** an instance where "Intranet Zuiddrecht" is `published` with three versions
- **WHEN** the migration runs
- **THEN** its newest version MUST be the published version and Jan MUST see exactly what he saw before the upgrade


#### Scenario: A dashboard that never had a version

- **GIVEN** a `draft` dashboard with no version rows
- **WHEN** the migration runs
- **THEN** it MUST have one version "Saved at upgrade", no published version, and its owner MUST see the draft bar


### Requirement: The draft bar says what colleagues see (REQ-PUB-007)

While a person who may change a dashboard views it and it has a draft, a bar MUST run under the header (board
`launchpad/LpDraft`): "You are working in a draft. Colleagues still see the version of {when} until you publish."
with View published version, Schedule and Publish now for whoever may publish, and without buttons but naming who
can publish for whoever may not. A scheduled draft's bar MUST read "This draft goes live on {when}. Until then
colleagues see the version of {when}." with Change schedule and Publish now. In edit mode the bar MUST sit under the
edit bar and offer Save and publish, which saves the draft and publishes in one request. Working in the dashboard
settings MUST show the same bar. No bar MUST be shown when the newest version is published, or when the dashboard
has no readers (REQ-PUB-002).

#### Scenario: Bar for a publisher

- **GIVEN** Femke opens "Intranet Zuiddrecht" with draft 15 and published 14
- **WHEN** the page renders
- **THEN** the bar MUST name the version of 2 October and offer View published version, Schedule and Publish now, and
  Publish now MUST make 15 the published version and remove the bar

#### Scenario: Save and publish in edit mode

- **GIVEN** Femke in edit mode with two unsaved changes
- **WHEN** she chooses Save and publish under the edit bar
- **THEN** one request MUST save the draft and publish it, edit mode MUST end and no bar MUST remain


#### Scenario: Viewing the published version

- **GIVEN** the same page with the bar
- **WHEN** Femke chooses View published version
- **THEN** the page MUST show version 14 read-only with the version bar (dashboard-versioning REQ-VERSUI-006)

## Non-Functional Requirements

- **Performance**: GET /api/dashboards MUST return within 500ms for users with up to 50 dashboards. GET /api/dashboard MUST return within 1 second including template distribution if needed.
- **Data integrity**: The single-active-dashboard invariant MUST be enforced consistently, even under concurrent requests from the same user.
- **Accessibility**: Dashboard management UI elements (create, edit, delete, activate) MUST be operable via keyboard and screen readers.
- **Localization**: All error messages and validation messages MUST support English and Dutch.

### Current Implementation Status

**Fully implemented:**
- REQ-DASH-001 (Create Personal Dashboard): `DashboardService::createDashboard()` delegates to `DashboardFactory::create()`. Default placements created via `createDefaultPlacements()` during first-time access.
- REQ-DASH-002 (List User Dashboards): `DashboardService::getUserDashboards()` calls `DashboardMapper::findByUserId()`. User-scoped, templates filtered out.
- REQ-DASH-003 (Get Active Dashboard): `DashboardService::getEffectiveDashboard()` follows the REQ-DASH-018 chain (start dashboard, template, group and start-page rungs, then own dashboards, then shared or template).
- REQ-DASH-004 (Update Dashboard): `DashboardService::updateDashboard()` with `applyDashboardUpdates()` handles name, description, gridColumns, placements.
- REQ-DASH-005 (Delete Dashboard): `DashboardService::deleteDashboard()` deletes placements then dashboard.
- REQ-DASH-006 (Activate Dashboard): `DashboardService::activateDashboard()` via `DashboardMapper::setActive()`.
- REQ-DASH-008 (Dashboard Type Enforcement): Admin templates via `AdminController`, user dashboards via `DashboardFactory`.
- REQ-DASH-009 (Dashboard Resolution Chain): `DashboardService::getEffectiveDashboard()` walks the REQ-DASH-018 order, the same as `resolveActiveDashboard()` for the page shell.
- REQ-DASH-018 (Active-dashboard resolution chain — multi-scope): `DashboardService::resolveActiveDashboard()` + 7-step chain, called from `PageController::index` and mirrored client-side in `useDashboardStore.resolveActive`.
- REQ-DASH-019 (Persist active-dashboard preference): `POST /api/dashboards/active` → `DashboardApiController::setActiveDashboard()` → `DashboardService::setActivePreference()`. Preference stored under `oc_preferences` key `active_dashboard_uuid`.
- REQ-DASH-020 (Fork as Personal): `DashboardService::forkAsPersonal()` wraps `WidgetPlacementMapper::cloneToDashboard()` in a single `IDBConnection::beginTransaction` — gated via `assertPersonalDashboardsAllowed()` (REQ-ASET-003) and resolved against the visible-to-user chain (REQ-DASH-013). Endpoint: `POST /api/dashboards/{uuid}/fork` on `DashboardApiController::fork`.
- REQ-DASH-021 (Fork is transactional): rollback covered by the wide `Throwable` catch in `forkAsPersonal()` — exercised by `DashboardServiceForkTest::testForkRollsBackOnPlacementCloneFailure`.
- REQ-DASH-022 (Shared resource references): `WidgetPlacementMapper::cloneToDashboard()` copies `tileIcon` and other `/apps/launchpad/resource/...` URLs verbatim — no resource bytes are duplicated. Cross-references the resource-uploads change.
- REQ-DASH-023 (Hierarchy + parent relationship): `Dashboard.parentUuid` column added by `Version001010Date20260502120000`; `DashboardService::createDashboard()` and `applyTreeUpdates()` route through `DashboardTreeService::validateParent()` for cycle/depth/parent-existence guards.
- REQ-DASH-024 (Slug uniqueness): `Dashboard.slug` column added in the same migration; `SlugGenerator::slugify()` derives slugs from names; `DashboardTreeService::validateSlugUnique()` enforces per-parent uniqueness with self-exclusion.
- REQ-DASH-025 (Computed path + breadcrumbs): `DashboardTreeService::computePath()` and `computeBreadcrumbs()` walk the ancestor chain; the `/api/dashboards/by-path/{path}` endpoint attaches both to the response.
- REQ-DASH-026 (Tree API endpoint): `GET /api/dashboards/tree` → `DashboardApiController::tree()` → `DashboardTreeService::getFullTree()`; nested structure with `{uuid, name, slug, sortOrder, children}`.
- REQ-DASH-027 (Path resolution): `GET /api/dashboards/by-path/{path}` → `DashboardApiController::byPath()` → `DashboardTreeService::resolvePath()`; case-insensitive segment match, trailing slashes ignored.
- REQ-DASH-028 (Cycle + depth): `DashboardTreeService::validateParent()` runs DFS over the moving subtree's descendants AND the proposed parent's ancestors; `assertDepthWithinCap()` enforces `Dashboard::MAX_DEPTH = 5`.
- REQ-DASH-029 (Sibling ordering): `Dashboard.sortOrder` column added in the same migration; `DashboardMapper::findByParent()` sorts `sort_order ASC, name ASC`.
- REQ-DASH-030 (Cascade delete guard): `DashboardService::deleteDashboard()` raises `DashboardHasChildrenException` when children exist and `cascade=false`; the controller maps to HTTP 409 with `{childCount}`. `DashboardTreeService::deleteSubtree()` walks the subtree in a transaction when `cascade=true`.
- REQ-DASH-031 (Publication-state schema): `Dashboard.publicationStatus` / `publishAt` / `publishedAt` columns added by `Version001011Date20260502130000`; entity exposes `STATUS_DRAFT` / `STATUS_PUBLISHED` / `STATUS_SCHEDULED` constants and `jsonSerialize()` includes all three fields.
- REQ-DASH-032 (Publish action): `POST /api/dashboards/{uuid}/publish` → `DashboardApiController::publish()` → `DashboardService::publish()`. Idempotent — `publishedAt` is only stamped on first publish; `publishAt` is cleared.
- REQ-DASH-033 (Unpublish action): `POST /api/dashboards/{uuid}/unpublish` → `DashboardApiController::unpublish()` → `DashboardService::unpublish()`. Preserves `publishedAt` for audit; clears `publishAt`.
- REQ-DASH-034 (Schedule action + lazy materialisation): `POST /api/dashboards/{uuid}/schedule` → `DashboardApiController::schedule()` → `DashboardService::schedule()`. `parseFuturePublishAt()` enforces strictly-future timestamps and raises `InvalidArgumentException` mapped to HTTP 400 (`publishAt must be a future timestamp`). `DashboardService::filterByPublicationState()` materialises scheduled rows whose `publishAt <= now()` as published at read time without a DB write. `DashboardService::materialiseScheduledDashboards()` (+ `DashboardMapper::findDueScheduled()`) provides the optional eager path.
- REQ-DASH-035 (Migration backfill): `DashboardTableBuilder::addPublicationColumns()` declares `publication_status` with `DEFAULT 'published'` so pre-existing rows are backfilled implicitly via the column default; `DashboardFactory::create()` overrides the default to `'draft'` for every new dashboard.
- REQ-DASH-036 (Draft visibility restrictions): `DashboardService::getVisibleToUser()` runs every mapper result and every share-reached row through `filterByPublicationState()` which hides `draft` and future-`scheduled` rows from non-owner non-admin viewers; admins receive everything via `safeIsAdmin()`.
- REQ-DASH-037 (Frontend store): `src/stores/dashboard.js` exports `STATUS_DRAFT`/`STATUS_PUBLISHED`/`STATUS_SCHEDULED` constants and `publishDashboard` / `unpublishDashboard` / `scheduleDashboard` / `effectivePublicationStatus` / `applyPublicationPatch` actions backed by `api.publishDashboard` / `api.unpublishDashboard` / `api.scheduleDashboard` HTTP helpers in `src/services/api.js`.
- REQ-DASH-038..044 (Per-language dashboard content variants): the full requirement set lives in the sibling capability `dashboard-language-content` (`openspec/specs/dashboard-language-content/spec.md`). `DashboardService::createDashboard()` calls `DashboardTranslationService::seedPrimaryFor()` after insert; `DashboardService::deleteDashboard()` cascades via `DashboardTranslationService::deleteAllForDashboard()` for both single-row and subtree paths so translation rows never outlive their parent dashboard.

**Not yet implemented:**
- REQ-DASH-001/007 validation: No name or gridColumns validation.
- REQ-DASH-004 grid reflow: Updating gridColumns does not reposition widgets.
- REQ-DASH-005 auto-activate after delete: Not implemented.
- REQ-DASH-005 cascade-delete conditional rules: Not explicitly handled.

### Standards & References
- Nextcloud Controller patterns: `OCP\AppFramework\Controller`, `#[NoAdminRequired]` attribute
- UUID generation: Custom UUID v4 implementation in `DashboardFactory::generateUuid()`
- WCAG 2.1 AA: Dashboard management UI elements should be keyboard-operable

### REQ-DASH-038: Dashboard request validator permission gating

The system MUST centralise dashboard create + update permission checks in `DashboardRequestValidator`, returning a `JSONResponse` (with status 403 and a localised error message) when a request is denied and `null` when it is allowed. Update requests with `placements === null` are treated as metadata-only and require only `canEditDashboardMetadata`; requests carrying placements require the stricter `canEditDashboard`. Create requests additionally MUST fail with 403 when the user already owns at least one dashboard and `canHaveMultipleDashboards()` is false.

#### Scenario: Metadata-only update allowed for users with metadata-edit permission

- GIVEN a user with `canEditDashboardMetadata = true` but `canEditDashboard = false` on a dashboard
- WHEN `checkUpdatePermissions(userId, dashboardId, placements: null)` is called
- THEN it returns `null` (allowed) and the caller proceeds with the update
@e2e exclude names a private controller check and its arguments (there is no DashboardRequestValidator class; the check is DashboardApiController::mayUpdate), and over HTTP a non-owner update is refused by DashboardService::updateDashboard anyway; pinned by tests/Unit/Controller/DashboardApiControllerActionsGoldenTest.php::testUpdateGuard and DashboardApiControllerUpdateAccessTest.php::testMetadataUpdateAsksTheMetadataPermission

#### Scenario: Layout update blocked for users without full edit permission

- GIVEN a user with `canEditDashboardMetadata = true` but `canEditDashboard = false`
- WHEN `checkUpdatePermissions(userId, dashboardId, placements: [...])` is called with a non-null placements array
- THEN it returns a `JSONResponse` with status 403 and body `{ "error": "Access denied" }`
@e2e exclude names a private controller check and its arguments (DashboardApiController::mayUpdate); pinned by tests/Unit/Controller/DashboardApiControllerActionsGoldenTest.php::testUpdateGuard and DashboardApiControllerUpdateAccessTest.php::testPlacementUpdateAsksTheEditPermission

#### Scenario: Multiple-dashboard creation blocked when admin setting is off

- GIVEN a user who already owns at least one dashboard
- AND the admin setting `canHaveMultipleDashboards(userId)` is false
- WHEN `checkCreatePermissions(userId)` is called
- THEN it returns a `JSONResponse` with status 403 and body `{ "error": "Multiple dashboards not allowed" }` (localised)

### REQ-DASH-039: Dashboard create-request parameter resolution

The system MUST accept dashboard creation parameters from EITHER a structured JSON body (a single `$name` parameter that is an array containing `name` and `description` keys) OR individual scalar parameters (`$name: string|null`, `$description: string|null`). When the structured-body form is used, missing `name` defaults to `'My Dashboard'` (untranslated) and missing `description` defaults to `null`. When the scalar form is used, a null name defaults to `$l10n->t('My Dashboard')` (translated). The update form MUST filter out null fields before persistence so that PATCH-style partial updates do not overwrite existing values.

#### Scenario: Resolve create params from JSON body

- GIVEN the request body parses to `['name' => 'Sales', 'description' => 'Q1 dashboard']`
- WHEN `resolveCreateParams($body, null)` is called
- THEN it returns `['name' => 'Sales', 'description' => 'Q1 dashboard']`

#### Scenario: Resolve create params from scalar inputs

- GIVEN `$name = null` and `$description = null`
- WHEN `resolveCreateParams(null, null)` is called
- THEN it returns `['name' => $l10n->t('My Dashboard'), 'description' => null]`

#### Scenario: Partial update preserves untouched fields

- GIVEN an existing dashboard with name `'A'`, description `'B'`, placements `[…]`
- WHEN `buildUpdateData(name: 'Renamed', description: null, placements: null)` is called
- THEN it returns `['name' => 'Renamed']` (description and placements are filtered out as nulls)

### REQ-DASH-040: Dashboard response envelope shape and status codes

The system MUST return every dashboard API response as a `JSONResponse` built through an injected `ResponseHelper` instance (`$this->responseHelper`), which the DI container constructs with its own `LoggerInterface`. Controllers MUST NOT call `ResponseHelper` statically. The envelope contract is:

- Success responses use `{...payload...}` with status 200 (default) or a caller-specified 2xx code
- Unauthorized responses use `{ "error": "Not logged in" }` with status 401
- Forbidden responses use `{ "error": <message> }` with status 403 (default message: `"Access denied"`)
- Error responses use `{ "error": <generic-message> }` with status 400 (or caller-specified)
- List responses MUST be serialized via `$this->responseHelper->serializeList()` which calls `jsonSerialize()` on each element. `serializeList()` is an instance method like the others, so every controller uses one call shape.

#### Scenario: Unauthorized helper returns canonical 401

- GIVEN no authenticated user
- WHEN a controller calls `$this->responseHelper->unauthorized()`
- THEN the response body is `{ "error": "Not logged in" }` with HTTP status 401
@e2e exclude a ResponseHelper call with chosen arguments; an anonymous request is refused by Nextcloud before any LaunchPad controller runs, so no request reaches this helper; pinned by tests/Unit/Controller/ResponseHelperTest.php::testUnauthorizedReturnsCanonical401

#### Scenario: Forbidden helper accepts custom message

- WHEN a controller calls `$this->responseHelper->forbidden('Dashboard creation not allowed')`
- THEN the response body is `{ "error": "Dashboard creation not allowed" }` with HTTP status 403
@e2e exclude a ResponseHelper call with chosen arguments; pinned by tests/Unit/Controller/ResponseHelperTest.php::testForbiddenAcceptsCustomMessage

#### Scenario: Success helper accepts custom status

- WHEN a controller calls `$this->responseHelper->success(['id' => 1], 201)`
- THEN the response body is `{ "id": 1 }` with HTTP status 201
@e2e exclude a ResponseHelper call with chosen arguments; pinned by tests/Unit/Controller/ResponseHelperTest.php::testSuccessAcceptsCustomStatus

#### Scenario: Serialize list of dashboards

- GIVEN an array of three `Dashboard` entities (each implementing `JsonSerializable`)
- WHEN a controller calls `$this->responseHelper->serializeList($dashboards)`
- THEN it returns an array of three associative arrays, each the result of calling `jsonSerialize()` on the corresponding entity
@e2e exclude a ResponseHelper call on in-memory entities; pinned by tests/Unit/Controller/ResponseHelperTest.php::testSerializeListCallsJsonSerializeOnEachEntity

### REQ-DASH-041: Exception-to-error response without message leak

The system MUST translate caught exceptions into JSON error responses via `$this->responseHelper->error()` without ever exposing the raw exception message to the client (ADR-005). The helper holds a non-optional `LoggerInterface` injected by the DI container, so every caught exception (message + stack) is recorded at ERROR level on the server; callers do not pass a logger. The client always receives a generic `$message` (default `"Operation failed"`) and the caller-specified HTTP status (default 400).

#### Scenario: Caught exception is logged and a generic error is returned

- GIVEN a controller catches `\RuntimeException('Database constraint X violated')`
- AND the controller has an injected `ResponseHelper`
- WHEN the controller calls `$this->responseHelper->error($e, 500, 'Could not save dashboard')`
- THEN the logger records the raw `'Database constraint X violated'` message at ERROR level with the exception in the context
- AND the response body is `{ "error": "Could not save dashboard" }` with HTTP status 500
@e2e exclude asserts what the server logger records for a thrown exception the test chooses; pinned by tests/Unit/Controller/ResponseHelperTest.php::testErrorLogsTheExceptionAndReturnsTheGenericMessage

#### Scenario: Default error is logged and stays generic

- GIVEN a controller catches `\RuntimeException('secret')`
- WHEN the controller calls `$this->responseHelper->error($e)`
- THEN the response body is `{ "error": "Operation failed" }` with HTTP status 400
- AND the logger records `'secret'` at ERROR level, so no caught exception goes unlogged
@e2e exclude asserts what the server logger records for a thrown exception the test chooses; pinned by tests/Unit/Controller/ResponseHelperTest.php::testDefaultErrorIsLoggedAndStaysGeneric

#### Notes (REQ-DASH-038..041)

- `ResponseHelper::error()` no longer has a "logger optional" path: the logger is a constructor dependency, so a caller cannot forget it (change `responsehelper-instance-api`).
- `serializeList()` assumes every element implements `jsonSerialize()` — passing plain arrays results in a fatal `Error: Call to a member function jsonSerialize() on array`. This is a precondition, not a defensive check.

### Requirement: Dashboards created in the same second keep their creation order

Dashboard lists ordered by creation time MUST break a tie on the creation timestamp by the dashboard id, ascending, so dashboards created in the same second are listed in the order they were created, on every supported database.

#### Scenario: Two child pages made in one go
- GIVEN the group dashboard "HR" with the children "Onboarding" and then "Vacation rules", created in the same second
- WHEN Sanne opens the dashboard switcher and expands "HR" on PostgreSQL
- THEN "Onboarding" is listed before "Vacation rules", on every load
@e2e tests/e2e/dashboards-tree-ui.spec.ts

### Requirement: Edit mode runs on the shared page editor (REQ-EDIT-010)

In edit mode the dashboard's grid MUST be the shared page editor (`CnPageEditor` from `@conduction/nextcloud-vue`,
hydra change `shared-page-editor-kit`), embedded: placing, moving, resizing, the widget menu and undo and redo are the
editor's, while the draft, its Save, the edit lock and the draft bar stay the dashboard's (REQ-EDIT-001..004). Every
change the editor makes MUST land in the draft only, and MUST NOT change a placement field the editor does not edit
(tile content, visibility rules, compulsory flags, translations). Out of edit mode the dashboard MUST render as before.

#### Scenario: A move through the editor is a draft change

- **GIVEN** the owner in edit mode
- **WHEN** they move a widget to another cell
- **THEN** the pill MUST read "Draft · 1 change", no request to store the widget MUST have been sent, and the
  placement's other fields MUST be unchanged

#### Scenario: Undo takes a change back

- **GIVEN** the owner in edit mode who moved one widget
- **WHEN** they choose Undo (or press Ctrl+Z)
- **THEN** the widget MUST be back in its cell and the pill MUST read "No changes"

#### Scenario: Configure keeps launchpad's windows

- **GIVEN** the owner in edit mode
- **WHEN** they choose Configure on a link tile
- **THEN** the tile form MUST open, and on a text widget the widget settings window MUST open

### Requirement: The dashboard settings window scrolls once and keeps its fields in line (REQ-DASH-047)

The dashboard settings window (board `launchpad/LpDashboardSettings`) MUST have exactly one element that scrolls its
content: the body under the tabs. The title and the tab strip MUST sit in the dialog's head and stay in place while the
body scrolls, and the icon grid MUST wrap instead of scrolling sideways. On the Details tab every select MUST show its
own label, not covered by its field; every hint MUST use one font size and start where its own field starts; the
Default dashboard switch MUST show its hint under its label; the Display heading MUST have room under it before the
Theme field; and a single select and a multiple select standing side by side (Opens in, Drill-down levels) MUST draw
their labels and their field edges on one line. This holds at 1440 and at 1024 px.

#### Scenario: The settings window scrolls in one area under a fixed head

- **GIVEN** the owner of a dashboard opens Dashboard settings at 1280 x 720
- **WHEN** they scroll the Details tab
- **THEN** exactly one element in the window MUST scroll its content
- **AND** the tab strip MUST be part of the dialog's head and MUST NOT move
- **AND** nothing MUST scroll by above the title

#### Scenario: Every Details field is labelled and its hint sits with it

- **GIVEN** the Details tab of the dashboard settings
- **WHEN** it renders
- **THEN** the Drill-down levels select MUST show its label "Drill-down levels" on top of its field
- **AND** the web address hint and the Parent dashboard hint MUST have the same font size, each starting where its own field starts
- **AND** the Default dashboard switch's hint MUST sit under its label

#### Scenario: The Display heading has room below it

- **GIVEN** the Details tab at 1440 px or at 1024 px
- **WHEN** it renders
- **THEN** the Theme field MUST start at least 4 px under the Display heading

#### Scenario: Opens in and Drill-down levels line up

- **GIVEN** the Details tab at 1440 px or at 1024 px
- **WHEN** Opens in (a single select) and Drill-down levels (a multiple select) stand side by side
- **THEN** their labels MUST stand on one line, and their field edges MUST stand on one line

### Requirement: Launchpad's dialogs use the shared dialog shell (REQ-DASH-048)

Launchpad's dialogs MUST be drawn on the shared dialog shell of `@conduction/nextcloud-vue` (its change `dialog-shell`):
the kicker above the title and the close button on the title's line in one header; Cancel before the primary action in
the footer; a danger confirm opening with focus on Cancel; Escape closing the dialog without acting. A tab whose actions
belong to the whole window (Versions) MUST put them in the dialog's footer, under its rule, and not in the tab's body.

#### Scenario: The delete confirm draws the shell

- **GIVEN** the owner in Dashboard settings
- **WHEN** they choose Delete dashboard
- **THEN** the confirm MUST show the kicker "Dashboard settings" above the title "Delete dashboard?", with the close button inside that header
- **AND** Cancel MUST stand before Delete, and Delete MUST carry the trash icon
- **AND** Cancel MUST have the focus
- **AND** Escape MUST close the confirm and leave the dashboard in place

#### Scenario: The Versions tab ends in the dialog footer

- **GIVEN** a dashboard with two saved versions, and its owner on the Versions tab with the older one chosen
- **WHEN** the tab renders
- **THEN** the dialog's footer MUST hold Close, View this version and Restore this version, in that order, 40 px tall, under a 1 px rule
- **AND** the tab's body MUST NOT hold its own Close button

#### Scenario: Cancel after a change asks Discard changes? with Discard in the danger colour

- **GIVEN** the owner in edit mode who changed the column count
- **WHEN** they choose Cancel in the edit bar
- **THEN** the question "Discard changes?" MUST show Discard outlined and written in the danger colour
- **AND** Discard MUST close edit mode

#### Scenario: Restore this version? lists what changes and offers Undo

- **GIVEN** a dashboard whose older version has no Label widget and whose newest version has one
- **WHEN** the owner restores the older version from the Versions tab
- **THEN** the question MUST list "Widget Label disappears" and name the newest version as the one the current state stays as
- **AND** after the restore the message MUST name that version and offer Undo

#### Scenario: With unsaved changes the restore question offers Save first

- **GIVEN** the owner in edit mode with one unsaved change
- **WHEN** they restore a version from the Versions tab
- **THEN** the question MUST say the unsaved changes will be lost and offer Restore without saving and Save first, and no plain Restore
- **AND** Save first MUST store the draft and close edit mode
