---
status: done
or-policy: reviewed-2026-06-01
---

# Admin Templates Specification

## Purpose

Admin templates allow Nextcloud administrators to create pre-configured dashboards that members of the targeted groups start from. A member chooses a template in New from a template (REQ-TMPL-025) and the system creates a personal copy of it; opening LaunchPad never makes a copy. This copy is an independent dashboard that the user can modify within the limits of the inherited permission level. Templates enable organizations to provide standardized dashboard layouts with compulsory widgets while still allowing user customization where appropriate.

## Storage policy

Admin templates and admin settings (including template configuration) persist
in LaunchPad's **local tables**: `oc_launchpad_dashboards` (template rows with
`type = 'admin_template'`) and `oc_launchpad_admin_settings` (key-value admin
config). This is a deliberate architectural decision.

**Requirement: MUST NOT store admin templates in OpenRegister.**
LaunchPad MUST work standalone — on a fresh Nextcloud installation with no
OpenRegister present, every template feature MUST function identically.
Templates MUST NOT be written to, read from, or depend on any OR register,
schema, or object store.

**Rationale:** (1) The existing REQ-TMPL-001..017 capability is fully shipped
and database-backed — switching storage models would be a breaking change.
(2) `WHERE type='admin_template'` is a single indexed query; OR object
retrieval would require a REST round-trip per template. (3) LaunchPad supports
installations without a GroupFolder and therefore without the OR filesystem
convention. (4) ACL is already provided by the dashboard-sharing capability.
See the `D1 — Storage divergence` note at the bottom of this spec.

**Exports/imports** of templates are as JSON files using the
`FILENAME_PATTERN` safe-name regex enforced by `FileService`
(see `openspec/specs/resource-uploads/spec.md`).

## Data Model

Admin templates are stored as dashboards in `oc_launchpad_dashboards` with `type: "admin_template"`. Additional template-specific fields:
- **targetGroups**: JSON string of Nextcloud group IDs (e.g., `["marketing", "all-staff"]`), accessed via `getTargetGroupsArray()`/`setTargetGroupsArray()`
- **isDefault**: SMALLINT (0/1) flag -- if 1 (true), this template is distributed to all users regardless of group membership
- **permissionLevel**: One of `view_only`, `add_only`, `full` -- inherited by user copies
- **userId**: Set to null for admin templates (they are not owned by a specific user)
- **basedOnTemplate**: Not used for templates themselves; used on user copies to reference the template ID

Templates own their widget placements (in `oc_launchpad_widget_placements`) which serve as the blueprint for user copies. The template's placements include `isCompulsory` flags that are copied to user dashboards. When a user copy is created, `TemplateService::createDashboardFromTemplate()` clones all placements from the template to the new user dashboard.

## Requirements

### Requirement: Create Admin Template (REQ-TMPL-001)

Nextcloud administrators MUST be able to create dashboard templates for distribution to users.

#### Scenario: Create a template targeting specific groups
- GIVEN a Nextcloud admin user
- WHEN they send POST /api/admin/templates with body:
  ```json
  {
    "name": "Marketing Dashboard",
    "description": "Standard dashboard for the marketing team",
    "targetGroups": ["marketing", "communications"],
    "isDefault": false,
    "permissionLevel": "add_only"
  }
  ```
- THEN the system MUST create a dashboard with `type: "admin_template"`
- AND `userId` MUST be set to null (admin templates are not owned by a specific user)
- AND `gridColumns` MUST default to 12
- AND the response MUST return HTTP 201 with the full template object

#### Scenario: Create a default template for all users
- GIVEN a Nextcloud admin user
- WHEN they send POST /api/admin/templates with body:
  ```json
  {
    "name": "Company Dashboard",
    "isDefault": true,
    "permissionLevel": "view_only",
    "targetGroups": []
  }
  ```
- THEN the system MUST create a template with `isDefault: 1`
- AND any previously default template MUST have its `isDefault` set to 0 via `clearDefaultTemplates()`
- AND this template MUST be distributed to all users regardless of group membership

#### Scenario: Non-admin user cannot create templates
- GIVEN a regular (non-admin) Nextcloud user "alice"
- WHEN she sends POST /api/admin/templates
- THEN the system MUST return HTTP 403
- AND the template MUST NOT be created

#### Scenario: Create template with invalid permission level
- GIVEN a Nextcloud admin user
- WHEN they send POST /api/admin/templates with `permissionLevel: "super_admin"`
- THEN the system MUST return HTTP 400 with a validation error
- AND only `view_only`, `add_only`, and `full` MUST be accepted
- NOTE: Permission level validation is NOT currently implemented -- any string is accepted
@e2e exclude never built: no permission-level check exists, AdminController::createTemplate passes `permissionLevel` to AdminTemplateService::createTemplate, which calls setPermissionLevel with the raw string (lib/Service/AdminTemplateService.php, createTemplate and updateTemplate); storing the valid levels `add_only` and `view_only` is cited under create-a-template-targeting-specific-groups and create-a-default-template-for-all-users (tests/e2e/admin-templates-crud.spec.ts)

#### Scenario: Create template with UUID generation
- GIVEN a Nextcloud admin user
- WHEN they create a new template
- THEN the system MUST assign a UUID v4 via `Ramsey\Uuid\Uuid::uuid4()` (unlike user dashboards which use a custom UUID generator in `DashboardFactory`)
- AND the UUID MUST be unique across all dashboards

### Requirement: List Admin Templates (REQ-TMPL-002)

Administrators MUST be able to view all existing templates with their configuration.

#### Scenario: List all templates
- GIVEN 3 admin templates exist: "Marketing Dashboard", "Company Dashboard" (default), "Engineering Dashboard"
- WHEN the admin sends GET /api/admin/templates
- THEN the system MUST return HTTP 200 with an array of all 3 templates
- AND each template MUST include: id, uuid, name, description, targetGroups, isDefault, permissionLevel, gridColumns, type, basedOnTemplate, isActive, createdAt, updatedAt

#### Scenario: Non-admin cannot list templates
- GIVEN a regular user "alice"
- WHEN she sends GET /api/admin/templates
- THEN the system MUST return HTTP 403

#### Scenario: Template list includes widget placement count
- GIVEN the "Marketing Dashboard" template has 6 widget placements
- WHEN the admin sends GET /api/admin/templates
- THEN the template object SHOULD include a widget_count field showing 6
- AND this helps admins understand the template's complexity at a glance
- NOTE: Widget count is NOT currently included in the list response
@e2e exclude never built: AdminController::listTemplates serialises the bare Dashboard entities (serializeList), which carry no widget count; the only `widgetCount` is on the template gallery entries (AdminTemplateService gallery, WidgetPlacementMapper::countByDashboardId), a different endpoint

#### Scenario: Empty template list
- GIVEN no admin templates have been created
- WHEN the admin sends GET /api/admin/templates
- THEN the system MUST return HTTP 200 with an empty array

@e2e exclude Needs an instance with no admin template at all; the e2e instance is shared and other suites' templates may be on it, and deleting them is not this suite's to do. Pinned by AdminTemplateServiceGalleryTest::testGalleryReturnsEmptyListWhenNoTemplates and AdminControllerRolesAndTemplatesTest::testListTemplatesSerialisesEveryTemplate.

#### Scenario: Templates filtered from user dashboard list
- GIVEN 3 admin templates and 2 user dashboards exist
- WHEN user "alice" sends GET /api/dashboards
- THEN the response MUST contain only her user dashboards
- AND admin templates MUST NOT appear in the user's dashboard list

### Requirement: Update Admin Template (REQ-TMPL-003)

Administrators MUST be able to modify template configuration including name, description, target groups, permission level, and grid columns.

#### Scenario: Update template target groups
- GIVEN template id 1 targets groups ["marketing"]
- WHEN the admin sends PUT /api/admin/templates/1 with body `{"targetGroups": ["marketing", "sales"]}`
- THEN the system MUST update the targetGroups
- AND newly targeted users (in "sales") MUST receive the template on their next dashboard load
- AND existing user copies for "marketing" users MUST NOT be affected

#### Scenario: Update template permission level
- GIVEN template id 1 has `permissionLevel: "add_only"`
- WHEN the admin sends PUT /api/admin/templates/1 with body `{"permissionLevel": "full"}`
- THEN the template's permissionLevel MUST be updated to "full"
- AND existing user copies MUST inherit the new permission level at runtime because `PermissionService::getEffectivePermissionLevel()` dynamically resolves from the source template via `basedOnTemplate`
- NOTE: This means permission level changes DO propagate to existing copies. The resolution chain is: template's level -> dashboard's own level -> admin default.

@e2e exclude covered by PermissionServiceTemplateLevelPropagationTest::testAnExistingCopyInheritsTheTemplatesNewLevel (phpunit; an existing copy resolves the template's new level, not its own, and falls back to its own level once the template is gone)

#### Scenario: Update template widget layout
- GIVEN template id 1 has 4 widget placements
- WHEN the admin adds a new widget to the template and repositions existing ones
- THEN the template's placements MUST be updated
- AND existing user copies MUST NOT be affected (placement copies are independent after creation)

#### Scenario: Mark template as default
- GIVEN template id 1 is not the default and template id 2 is the default
- WHEN the admin sends PUT /api/admin/templates/1 with body `{"isDefault": true}`
- THEN template 1 MUST become the default
- AND template 2 MUST have `isDefault` set to 0 (false) -- enforced by `clearDefaultTemplates()` called before setting the new default

#### Scenario: Non-admin cannot update templates
- GIVEN template id 1 exists
- WHEN regular user "alice" sends PUT /api/admin/templates/1
- THEN the system MUST return HTTP 403

### Requirement: Delete Admin Template (REQ-TMPL-004)

Administrators MUST be able to delete templates, with proper cleanup of associated widget placements.

#### Scenario: Delete a template with no user copies
- GIVEN template id 1 has no user copies
- WHEN the admin sends DELETE /api/admin/templates/1
- THEN the system MUST delete the template
- AND all template widget placements MUST be cascade-deleted via `placementMapper->deleteByDashboardId()`
- AND the response MUST return HTTP 200

#### Scenario: Delete a template with existing user copies
- GIVEN template id 1 has been copied to 15 users
- WHEN the admin sends DELETE /api/admin/templates/1
- THEN the system MUST delete the template
- AND existing user copies MUST NOT be affected (they are independent dashboards)
- AND user copies with `basedOnTemplate: 1` will fall back to their own `permissionLevel` or admin default since the template no longer exists (caught by `DoesNotExistException` in `getEffectivePermissionLevel()`)

#### Scenario: Non-admin cannot delete templates
- GIVEN template id 1 exists
- WHEN regular user "alice" sends DELETE /api/admin/templates/1
- THEN the system MUST return HTTP 403

#### Scenario: Delete non-template dashboard via template endpoint
- GIVEN dashboard id 5 is a user dashboard (type: "user"), not an admin template
- WHEN the admin sends DELETE /api/admin/templates/5
- THEN the system MUST throw an exception indicating "Not an admin template"
- AND the dashboard MUST NOT be deleted

#### Scenario: Delete the default template
- GIVEN template id 1 is the default template (`isDefault: true`)
- WHEN the admin deletes template id 1
- THEN the system MUST delete the template
- AND no template MUST be the default afterward (this is allowed)
- AND new users without a group-targeted template will get no template on first access

@e2e exclude covered by AdminTemplateDefaultAndDeleteTest::testDeletingTheDefaultTemplateIsAllowedWithoutPromotingAnother (phpunit; the template is deleted and no other template is promoted or updated)

### Requirement: Template Distribution on First Access (REQ-TMPL-005)

When a user accesses LaunchPad for the first time, the system MUST create personal copies of matching templates via the `DashboardResolver` chain.

#### Scenario: First-time user receives default template
- GIVEN a default template "Company Dashboard" exists with `isDefault: true` and 5 widget placements (3 compulsory)
- AND user "alice" has never opened LaunchPad
- WHEN alice navigates to LaunchPad (triggers GET /api/dashboard)
- THEN the system MUST create a personal dashboard for alice as a copy of the template
- AND the copy MUST have `type: "user"` and `userId: "alice"`
- AND the copy MUST inherit the template's permissionLevel
- AND the copy MUST include all 5 widget placements with their positions, sizes, and isCompulsory flags
- AND `basedOnTemplate` on the copy MUST reference the template's ID
- AND the copy MUST be set as alice's active dashboard

@e2e exclude covered by TemplateServiceDistributionTest::testFirstCopyIsAnActiveUserDashboardBasedOnTheTemplate and ::testCopyKeepsEveryPlacementWithItsPositionSizeAndCompulsoryFlag (phpunit; the copy's type, owner, template reference, permission level, active flag and placements). The GET /api/dashboard trigger is not part of these tests.

#### Scenario: First-time user receives group-targeted template
- GIVEN template "Marketing Dashboard" targets groups ["marketing"]
- AND user "bob" is a member of the "marketing" group
- AND bob has never opened LaunchPad
- WHEN bob navigates to LaunchPad
- THEN the system MUST create a personal copy of "Marketing Dashboard" for bob
- NOTE: `TemplateService::getApplicableTemplate()` returns only ONE template (a group-targeted template takes priority over the default; REQ-TMPL-021 says which one when several target the user's groups). Multiple template distribution is NOT implemented.

#### Scenario: First-time user not in any target group
- GIVEN template "Marketing Dashboard" targets groups ["marketing"]
- AND no default template exists
- AND user "carol" is only in the "engineering" group
- WHEN carol navigates to LaunchPad
- THEN the system MUST NOT create any dashboard for carol from the marketing template
- AND if `allowUserDashboards` is true, the system MUST create a default "My Dashboard" with recommendations and activity widgets

@e2e exclude The last clause needs an instance without the dashboard for everyone: SeedDefaultDashboard seeds it on install, it outranks the personal "My Dashboard" (DashboardService::resolveRoleLayoutOrDefaultGroupDashboard), and removing it would empty a fixture every suite uses. The personal path is pinned by DashboardServiceCreateDefaultsTest::testSeedDefaultsInsertsThreeTilesAndFilesWidget (which also shows the bundle is tiles and a files widget, not recommendations and activity). The THEN clause runs in tests/e2e/template-reaches-member.spec.ts (the outsider test).

#### Scenario: Template already distributed to user
- GIVEN user "alice" already has a personal copy of template "Company Dashboard"
- WHEN alice navigates to LaunchPad again
- THEN the system MUST NOT create a duplicate copy
- AND `DashboardResolver::tryGetActiveDashboard()` MUST find her existing dashboard first

#### Scenario: Multiple templates match the user
- GIVEN templates "Company Dashboard" (default) and "Marketing Dashboard" (targets marketing group)
- AND user "alice" is in the "marketing" group
- WHEN alice navigates to LaunchPad for the first time
- THEN alice MUST receive a copy of "Marketing Dashboard" (group-targeted template takes priority over default)
- NOTE: Only ONE template per first-access. Group-targeted templates are evaluated first; the default template is the fallback.

### Requirement: Template Copy Independence (REQ-TMPL-006)

User copies of templates MUST be fully independent from the source template after creation, with the exception of permission level resolution.

#### Scenario: User modifies their template copy
- GIVEN user "alice" has a copy of "Marketing Dashboard" with `permissionLevel: "add_only"`
- WHEN she adds a new widget to her copy
- THEN the template MUST NOT be modified
- AND other users' copies MUST NOT be affected

#### Scenario: Admin updates template after distribution
- GIVEN template "Marketing Dashboard" has been copied to 10 users
- WHEN the admin adds a new widget to the template
- THEN existing user copies MUST NOT receive the new widget
- AND only new copies created after the change MUST include the new widget

#### Scenario: Admin deletes template after distribution
- GIVEN template "Marketing Dashboard" has been copied to user "alice"
- WHEN the admin deletes the template
- THEN alice's copy MUST continue to function normally
- AND alice's dashboard MUST retain all placements
- AND permission resolution MUST fall back to the dashboard's own `permissionLevel` (template lookup caught by `DoesNotExistException`)

### Requirement: Template Widget Management (REQ-TMPL-007)

Administrators MUST be able to manage widget placements on templates using the same API as regular dashboards.

#### Scenario: Add widget to template
- GIVEN template id 1 exists
- WHEN the admin sends POST /api/dashboard/1/widgets with widget data including `isCompulsory: 1`
- THEN the widget placement MUST be created on the template
- AND `isCompulsory` MUST be set to 1

#### Scenario: Remove widget from template
- GIVEN template id 1 has widget placement id 20
- WHEN the admin sends DELETE /api/widgets/20
- THEN the placement MUST be removed from the template
- AND existing user copies MUST NOT be affected

#### Scenario: Configure template grid layout
- GIVEN template id 1 exists
- WHEN the admin arranges widgets on the template via the grid
- THEN the positions MUST be saved as the template's widget placements
- AND new user copies MUST receive these exact positions
@e2e exclude never built: no page opens an admin template on the grid, src/ has no route or view that loads a dashboard of type `admin_template` (TemplatesPage.vue edits metadata only, TemplateEditorModal.vue has no grid); positioning a template's widgets through the placement API is cited under update-template-widget-layout (tests/e2e/admin-templates-template-widgets.spec.ts)

#### Scenario: Template placements include tile data
- GIVEN the admin adds a tile placement to template id 1 with inline tile data (tileTitle, tileIcon, etc.)
- WHEN the template is distributed to users
- THEN the tile placement MUST be cloned with all inline tile data via `clonePlacement()`
- AND the user copy MUST render the tile identically to the template

### Requirement: Only One Default Template (REQ-TMPL-008)

The system MUST enforce that at most one template is marked as the default at any time.

#### Scenario: Set a template as default when no default exists
- GIVEN no template has `isDefault: true`
- WHEN the admin creates or updates a template with `isDefault: true`
- THEN that template MUST become the default
- AND no other templates MUST be affected

#### Scenario: Set a template as default when another is already default
- GIVEN template "Company Dashboard" has `isDefault: true`
- WHEN the admin sets template "New Dashboard" as the default
- THEN "New Dashboard" MUST become the default
- AND "Company Dashboard" MUST have `isDefault` set to 0 (false)
- AND `clearDefaultTemplates()` MUST be called before setting the new default

#### Scenario: Remove default status from the only default template
- GIVEN template "Company Dashboard" has `isDefault: true`
- WHEN the admin sends PUT /api/admin/templates/1 with body `{"isDefault": false}`
- THEN the template MUST have `isDefault` set to 0 (false)
- AND no template MUST be the default (this is allowed)

### Requirement: Get Template with Placements (REQ-TMPL-009)

Administrators MUST be able to retrieve a specific template along with all its widget placements for editing.

#### Scenario: Get template with its placements
- GIVEN template id 1 has 6 widget placements
- WHEN the admin sends GET /api/admin/templates/1
- THEN the system MUST return the template object and an array of its 6 placements
- AND the response MUST include both the template entity and its placements as separate keys

#### Scenario: Get non-template dashboard via template endpoint
- GIVEN dashboard id 5 is a user dashboard (type: "user")
- WHEN the admin sends GET /api/admin/templates/5
- THEN the system MUST throw an exception indicating "Not an admin template"

#### Scenario: Get template with no placements
- GIVEN template id 2 exists but has no widget placements
- WHEN the admin sends GET /api/admin/templates/2
- THEN the system MUST return the template object with an empty placements array

### Requirement: Template Group Resolution (REQ-TMPL-010)

Template distribution MUST use Nextcloud's `IGroupManager` API to resolve user group memberships accurately.

#### Scenario: User added to a target group after template creation
- GIVEN template "Marketing Dashboard" targets groups ["marketing"]
- AND user "alice" was not in the "marketing" group when the template was created
- AND alice is later added to the "marketing" group
- WHEN alice opens LaunchPad for the first time
- THEN the system MUST distribute the "Marketing Dashboard" template to alice
- AND group membership MUST be checked at access time, not at template creation time

#### Scenario: User removed from a target group after receiving template
- GIVEN user "alice" received a copy of "Marketing Dashboard" while in the "marketing" group
- AND alice is later removed from the "marketing" group
- WHEN alice continues to use LaunchPad
- THEN alice's copy MUST continue to function normally
- AND the copy MUST NOT be deleted or revoked

#### Scenario: Template targets non-existent group
@e2e exclude covered by tests/Unit/Service/TemplateAudienceTest.php::testOffers (a group nobody is in) and tests/Unit/Service/AdminTemplateServiceTest.php::testResolvePrimaryGroupToleratesStaleGroupIds (phpunit)
- GIVEN template "Test Dashboard" targets groups ["nonexistent-group"]
- WHEN any user opens LaunchPad
- THEN the template MUST NOT match any user (no user is in a non-existent group)
- AND the system MUST NOT throw errors during group resolution

### Requirement: Template Administration UI (REQ-TMPL-011)

The admin settings page MUST provide a UI for managing templates.

#### Scenario: Template list in admin settings
- GIVEN the admin opens the LaunchPad admin settings page
- THEN a template management section MUST be displayed
- AND all existing templates MUST be listed with their name, target groups, and default status

#### Scenario: Create template via admin UI
- GIVEN the admin clicks "Create Template" in the admin settings
- THEN a modal dialog MUST appear with fields for name, description, target groups, permission level, and default status
- AND the admin MUST be able to save the new template

#### Scenario: Group selection in template editor
- GIVEN the admin opens the template editor
- THEN a group selector MUST allow selecting from available Nextcloud groups
- NOTE: The current implementation uses `NcSelectTags` but `availableGroups` is hardcoded to an empty array. Groups are NOT fetched from the server.

### Requirement: Primary-group resolution for workspace routing (REQ-TMPL-012)

The system MUST expose a pure function `resolvePrimaryGroup(string $userId): string` that returns the Nextcloud group ID whose `group_shared` dashboards the user should see, OR the literal string `'default'` when no match is found. The algorithm MUST be:

1. Read the admin-configured ordered list of group IDs from `admin_settings.group_order` (JSON `string[]`, default `[]`).
2. Read the user's Nextcloud group memberships via `IGroupManager::getUserGroupIds($userId)`.
3. Walk `group_order` left-to-right and return the first group ID that also appears in the user's memberships.
4. If no match, return the literal string `'default'`.

The function MUST be deterministic and idempotent (no writes).

#### Scenario: First match wins by admin-configured priority

- GIVEN admin has set `group_order = ["engineering", "all-staff"]`
- AND user "alice" belongs to groups: `["all-staff", "engineering", "marketing"]`
- WHEN `resolvePrimaryGroup("alice")` is called
- THEN it MUST return `"engineering"` (because engineering appears first in group_order, even though all-staff is alphabetically earlier in alice's groups)

#### Scenario: User in no active group falls through to default sentinel

- GIVEN admin has set `group_order = ["engineering", "executives"]`
- AND user "carol" belongs only to groups: `["support"]`
- WHEN `resolvePrimaryGroup("carol")` is called
- THEN it MUST return `"default"`

#### Scenario: Empty group_order always returns default

- GIVEN admin has not configured any active groups (`group_order = []`)
- WHEN `resolvePrimaryGroup` is called for any user
- THEN it MUST return `"default"` regardless of the user's actual group memberships

#### Scenario: Configured group that the user is NOT in is skipped

- GIVEN `group_order = ["executives", "engineering"]`
- AND user "bob" belongs to: `["engineering", "support"]`
- WHEN `resolvePrimaryGroup("bob")` is called
- THEN it MUST skip "executives" and return `"engineering"`

#### Scenario: Configured group that no longer exists in Nextcloud is harmless

- GIVEN `group_order = ["deleted-group", "engineering"]`
- AND the Nextcloud group "deleted-group" has been removed
- AND user "alice" belongs to: `["engineering"]`
- WHEN `resolvePrimaryGroup("alice")` is called
- THEN it MUST return `"engineering"`
- AND MUST NOT raise an error
- NOTE: Cleanup of stale group IDs in `group_order` is the admin UI's responsibility; the resolver MUST be tolerant.

### Requirement: Resolver is the single routing authority (REQ-TMPL-013)

All workspace-rendering and dashboard-resolution code paths (REQ-DASH-013, REQ-DASH-018) MUST consult `resolvePrimaryGroup` for the user's primary group. There MUST NOT be parallel implementations of this lookup.

#### Scenario: Single source of truth

- GIVEN any future capability needs the user's primary workspace group
- WHEN it computes a group ID
- THEN it MUST go through `AdminTemplateService::resolvePrimaryGroup` (or its declared service interface)
- AND duplicating the algorithm inline is forbidden by code review

@e2e exclude A code-review rule about where code lives, with no runtime behaviour. Pinned by AdminTemplateServiceGrepGuardTest::testIGroupManagerCallIsConfinedToResolver.

### Requirement: Template Gallery Endpoint (REQ-TMPL-014)

The system MUST expose a read-only gallery endpoint that lists the `admin_template` dashboards offered to the calling user (REQ-TMPL-018) with metadata suitable for discovery and instantiation.

> NOTE (D2 — Index): The `WHERE type='admin_template' AND templateCategory=?` filter path MUST be backed by a composite index on `(type, templateCategory)`. The migration adding the three new metadata columns MUST also add this composite index to keep the optional category-filter query indexed at scale. The base `WHERE type='admin_template'` path already benefits from the existing index on `type`.

#### Scenario: List all templates in gallery

- GIVEN 3 admin templates exist with `templateCategory: 'marketing'`, `'engineering'`, and `null`
- WHEN a logged-in user sends `GET /api/templates/gallery`
- THEN the system MUST return HTTP 200 with an array of 3 template objects
- AND each object MUST include: `uuid`, `name`, `description`, `category` (nullable string), `previewImage` (nullable URL), `gridColumns`, `widgetCount` (count of widget placements), `lastUpdatedAt`
- AND the response MUST NOT include the widget tree or `isCompulsory` flag details (gallery is a list view, not a render)

#### Scenario: Filter gallery by category

- GIVEN 5 templates exist: 2 with `templateCategory: 'marketing'`, 2 with `templateCategory: 'engineering'`, 1 with `templateCategory: null`
- WHEN a logged-in user sends `GET /api/templates/gallery?category=marketing`
- THEN the system MUST return HTTP 200 with an array of 2 templates
- AND the response MUST contain only templates where `templateCategory = 'marketing'`

#### Scenario: Default sort order

- GIVEN multiple templates exist with various categories and names
- WHEN a user sends `GET /api/templates/gallery` (no sort parameter)
- THEN results MUST be sorted first by `templateCategory` (null last), then by `name` alphabetically
- AND this enables consistent ordering for pagination

#### Scenario: Sort by recency

- GIVEN 3 templates with `lastUpdatedAt` values: "2026-05-01 10:00:00", "2026-04-30 14:30:00", "2026-05-01 09:15:00"
- WHEN a user sends `GET /api/templates/gallery?sort=updatedAt`
- THEN the system MUST return results sorted by `lastUpdatedAt` descending (most recent first)
- AND HTTP 200 MUST be returned

#### Scenario: Gallery includes category null templates

- GIVEN a template has `templateCategory: null`
- WHEN a user calls `GET /api/templates/gallery` without category filter
- THEN the template MUST be included
- AND when calling `GET /api/templates/gallery?category=marketing`, the template with `null` category MUST NOT be included

### Requirement: The gallery offers a template to the groups it names (REQ-TMPL-018)

The gallery (`GET /api/templates/gallery` and the MCP tool `launchpad.listTemplates`) MUST list only the admin templates offered to the calling user. A template is offered to a user when its `targetGroups` is empty, contains the `default` group, or contains one of the user's groups. Forking (`POST /api/dashboards/{uuid}/fork` and the MCP tool `launchpad.forkDashboard`) MUST accept exactly the templates the gallery offers the user, as well as the dashboards the user can see, and MUST answer any other template as not found.

#### Scenario: The gallery lists the templates for the user's groups

- GIVEN admin templates for no group, for the `default` group, for group `sales` and for group `finance`
- AND user "alice" is a member of `sales` only
- WHEN alice sends `GET /api/templates/gallery`
- THEN the response MUST list the first three templates
- AND it MUST NOT list the template for `finance`

#### Scenario: A fork accepts exactly what the gallery offers

- GIVEN the templates of the previous scenario
- WHEN alice forks the template for `sales`
- THEN she MUST get a personal copy of it
- AND forking the template for `finance` MUST answer HTTP 404, as for a dashboard she cannot see

### Requirement: Template Metadata Fields (REQ-TMPL-016)

Admin templates MUST support three new metadata fields for categorization and discovery: `templateCategory` (VARCHAR 64, nullable), `templateDescription` (TEXT, nullable), and `templatePreviewImage` (TEXT, nullable). The fields are stored as nullable columns on `oc_launchpad_dashboards` and only meaningful for rows with `type = 'admin_template'`.

#### Scenario: Template metadata in gallery response

- GIVEN a template with `templateCategory: 'marketing'`, `templateDescription: 'Use for campaign planning'`, `templatePreviewImage: 'https://example.com/img.png'`
- WHEN a user retrieves the template via `GET /api/templates/gallery`
- THEN the response MUST include all three metadata fields exactly as stored

#### Scenario: Metadata persists across updates

- GIVEN a template with `templateCategory: 'engineering'`
- WHEN an admin sends `PUT /api/admin/templates/{id}` to update the template name (via existing REQ-TMPL-003 endpoint)
- THEN `templateCategory` MUST remain `'engineering'` (unchanged)

#### Scenario: Update template metadata via save-as-template

- GIVEN user "alice" saves her dashboard as a template with `category: 'product'`
- THEN the new template's `templateCategory` MUST be set to `'product'`

@e2e exclude Never built: there is no save-as-template route in appinfo/routes.php and no saveAsTemplate in lib/ or src/ in any commit (`git log --all -S saveAsTemplate -- lib appinfo src` is empty); tasks 4.2 and 5.3 of the archived dashboard-templates change are unchecked.

#### Scenario: Template description field length

- GIVEN a user provides a `description` string of 500 characters when calling save-as-template
- THEN the system MUST accept and store the full 500 characters (unlike the regular `description` field, which may be shorter)
- NOTE: The `templateDescription` column stores longer text; validation MUST NOT truncate

@e2e exclude Never built: it is a save-as-template scenario, and that endpoint does not exist (see the scenario above).

#### Scenario: Metadata fields are nullable

- GIVEN a template with all metadata fields set to null
- WHEN the template is returned via any API endpoint
- THEN the response MUST include the fields with null values
- AND no error MUST be thrown

### Requirement: Preview Image Upload Endpoint (REQ-TMPL-017)

Administrators MUST be able to upload a preview image for a template, persisted using the existing resource-uploads ("custom-icon-upload") pipeline. The endpoint accepts a base64 data URL body so it shares MIME validation, SVG sanitisation, and the 5 MB size cap with `POST /api/resources`.

> NOTE (D4 — resource-uploads pipeline reuse): The `POST /api/admin/templates/{uuid}/preview-image` endpoint MUST delegate persistence to {@see ResourceService::upload()}. The body shape is `{base64: 'data:image/<type>;base64,<bytes>'}`. Allowed image types are PNG, JPG, GIF, WebP, SVG (sanitised). The persisted public URL is written to `templatePreviewImage` and returned as `{previewImage: '<url>'}`. Do not introduce a parallel image-persistence mechanism.

#### Scenario: Upload preview image for a template

- GIVEN an admin user and an admin template with UUID "abc123"
- WHEN the admin sends `POST /api/admin/templates/abc123/preview-image` with a JSON body containing `{base64: 'data:image/png;base64,<bytes>'}`
- THEN the system MUST save the image via the resource-uploads pipeline
- AND the image MUST be persisted under `<appdata>/resources/` with a high-entropy filename
- AND the template's `templatePreviewImage` field MUST be updated with the URL
- AND the response MUST return HTTP 200 with `{"status": "success", "previewImage": "/apps/launchpad/resource/<filename>"}`

#### Scenario: Non-admin cannot upload preview image

- GIVEN a regular user "alice"
- WHEN she sends `POST /api/admin/templates/abc123/preview-image` with a base64 image
- THEN the system MUST return HTTP 403
- AND the template's `templatePreviewImage` MUST NOT be modified

#### Scenario: Upload replaces previous preview image

- GIVEN a template with `templatePreviewImage: '/apps/launchpad/resource/old.png'`
- WHEN an admin uploads a new image via `POST /api/admin/templates/{uuid}/preview-image`
- THEN the system MUST overwrite the column with the new URL
- AND `templatePreviewImage` MUST point to the new image
- AND the old image file MAY be cleaned up (implementation-dependent)

#### Scenario: Invalid file format is rejected

- GIVEN an admin sends `POST /api/admin/templates/abc123/preview-image` with a `data:application/pdf;...` body
- THEN the system MUST return HTTP 400 with an `invalid_image` error code
- AND only image formats (PNG, JPG, GIF, WebP, SVG) MUST be accepted

#### Scenario: Preview image URL in gallery response

- GIVEN a template with a recently uploaded preview image
- WHEN a user calls `GET /api/templates/gallery`
- THEN the template object MUST include the `previewImage` URL
- AND the image MUST be immediately accessible (no delay)

> NOTE (D1 — Storage divergence): LaunchPad stores templates as `type='admin_template'` rows in `oc_launchpad_dashboards`. This is a deliberate and permanent divergence from the reference implementation's `/{lang}/_templates/` filesystem-folder convention. Reasons: (1) the existing REQ-TMPL-001..011 capability is already shipped — switching storage models would be a breaking change; (2) `WHERE type='admin_template'` is a single indexed query; the filesystem approach requires a full page-tree walk with path-segment string-matching; (3) DB enum cleanly separates kind from location; (4) LaunchPad supports DB-backed dashboards that have no GroupFolder and therefore no `_templates/` folder — a cross-backend representation requires the DB type column; (5) ACL equivalence is already provided by the `dashboard-sharing` capability. Do not attempt to converge on the filesystem-folder approach.

### Requirement: REQ-RESYNC-001 Re-sync action pushes template updates to existing copies

Administrators MUST be able to push an updated admin template to its already-provisioned user copies via `POST /api/admin/templates/{id}/resync`, choosing a `strategy` of `overwrite` or `merge`. The action MUST be restricted to Nextcloud admins and MUST target only copies whose `basedOnTemplate` references the given template. Re-sync is an explicit, opt-in override of template copy independence (REQ-TMPL-006); first-access distribution (REQ-TMPL-005) MUST be unaffected.

A re-sync MUST write the change to each copy as a draft (publication-is-a-version, dashboards REQ-PUB-001): the copy gets one new version, and colleagues who read the copy keep the published version until it is published. A copy nobody else can see publishes the new version at once (dashboards REQ-PUB-002). With `publishCopies: true` (the re-sync window's "Publish all copies") every changed copy MUST publish its new version, inline and in the background job alike. A dry run MUST NOT publish.

#### Scenario: Admin re-syncs a template to existing copies

- GIVEN admin template id 1 has been provisioned to 12 users
- AND the admin has since added a widget and fixed a link on the template
- WHEN the admin sends `POST /api/admin/templates/1/resync` with body `{"strategy": "overwrite", "dryRun": false}`
- THEN the system MUST apply the template layout to all 12 provisioned copies
- AND the response MUST report the number of affected copies

#### Scenario: A re-sync writes a draft on a copy colleagues read

- GIVEN Pieter's copy of template 1 is shared with Jan and has version 4 published
- WHEN the admin re-syncs template 1 without `publishCopies`
- THEN Pieter's copy MUST hold a new version 5 with the template's change
- AND version 4 MUST stay published, so Jan still sees version 4

@e2e exclude covered by TemplateResyncServiceTest::testAReSyncedCopyGetsAVersionByTheTemplate, TemplateResyncServiceTest::testAReSyncWritesADraftOnTheCopy and DashboardPublicationServiceTest::testASaveWithoutReadersPublishes (phpunit)

#### Scenario: Publish all copies

- GIVEN Pieter's copy of template 1 is shared with Jan and has version 4 published
- WHEN the admin chooses "Publish all copies" and pushes the change
- THEN version 5 MUST be published on Pieter's copy, so Jan sees the change

@e2e exclude covered by TemplateResyncServiceTest::testPublishAllCopiesPublishesEachCopy and DashboardPublicationServiceTest::testASaveWithoutReadersPublishes (phpunit)

#### Scenario: Non-admin cannot re-sync

- GIVEN admin template id 1 exists with provisioned copies
- WHEN regular user "alice" sends `POST /api/admin/templates/1/resync`
- THEN the system MUST return HTTP 403
- AND no user copy MUST be modified

#### Scenario: Re-sync rejects a non-template dashboard

- GIVEN dashboard id 5 is a user dashboard (`type: "user"`), not an admin template
- WHEN the admin sends `POST /api/admin/templates/5/resync`
- THEN the system MUST return an error indicating "Not an admin template"
- AND no dashboards MUST be modified

#### Scenario: Invalid strategy is rejected

- GIVEN admin template id 1 exists
- WHEN the admin sends `POST /api/admin/templates/1/resync` with body `{"strategy": "replace-all"}`
- THEN the system MUST return HTTP 400
- AND only `overwrite` and `merge` MUST be accepted

### Requirement: REQ-RESYNC-002 Dry-run reports the plan without mutating

The re-sync action MUST support a dry-run mode (`dryRun: true`) that computes and returns the planned changes — the set of affected copies and, per copy, the placements that would be added, updated, removed, and preserved — WITHOUT modifying any dashboard, placement, audit record, or notification.

#### Scenario: Dry-run reports affected copies without mutating

- GIVEN admin template id 1 has been provisioned to 8 users
- WHEN the admin sends `POST /api/admin/templates/1/resync` with body `{"strategy": "merge", "dryRun": true}`
- THEN the system MUST return HTTP 200 with a plan listing the 8 affected copies
- AND the plan MUST include, per copy, the counts of placements to add, update, remove, and preserve
- AND NO dashboard or widget placement MUST be modified
- AND NO audit record MUST be written and NO notification MUST be sent

#### Scenario: Dry-run on an up-to-date template reports no changes

- GIVEN admin template id 1 was already re-synced and has not changed since
- WHEN the admin sends `POST /api/admin/templates/1/resync` with `{"strategy": "overwrite", "dryRun": true}`
- THEN the plan MUST report zero placements to add, update, or remove for every copy

### Requirement: REQ-RESYNC-003 Merge strategy preserves user-added widgets

Under `strategy: "merge"`, the re-sync MUST reconcile template-origin placements onto each copy (add new template placements, update moved or changed template placements, remove placements the admin deleted from the template) while PRESERVING each user's personally-added widgets — placements the user added after provisioning that do not originate from the template. Under `strategy: "overwrite"`, the copy's layout MUST be replaced with the current template layout.

#### Scenario: Merge keeps user additions while applying template changes

- GIVEN user "alice" has a copy of template id 1 to which she added a personal "Notes" widget
- AND the admin added a new "Announcements" widget to the template and repositioned an existing one
- WHEN the admin re-syncs template id 1 with `{"strategy": "merge", "dryRun": false}`
- THEN alice's copy MUST gain the "Announcements" widget and reflect the repositioned template widget
- AND alice's personal "Notes" widget MUST remain on her copy unchanged

#### Scenario: Overwrite replaces the layout

- GIVEN user "bob" has a copy of template id 1 with a personally-added widget and a moved template widget
- WHEN the admin re-syncs template id 1 with `{"strategy": "overwrite", "dryRun": false}`
- THEN bob's copy layout MUST match the current template layout
- AND bob's personally-added widget MUST NOT be present after the overwrite

#### Scenario: Template widget removed by admin is removed under merge

- GIVEN template id 1 previously had a "Links" widget that all copies received
- AND the admin has since deleted the "Links" widget from the template
- WHEN the admin re-syncs with `{"strategy": "merge"}`
- THEN the template-origin "Links" widget MUST be removed from each copy
- AND user-added widgets on those copies MUST remain

### Requirement: REQ-RESYNC-004 Compulsory widgets are always reconciled

Regardless of the chosen strategy, re-sync MUST reconcile compulsory widgets against the template: a compulsory widget missing from a copy MUST be restored, and a compulsory widget's position and flags MUST be aligned to the template. Compulsory widgets are the org-controlled surface and MUST NOT be left stale by either strategy.

#### Scenario: Compulsory widget restored under merge

- GIVEN template id 1 has a compulsory "Company News" widget
- AND user "carol" managed to remove it from her copy
- WHEN the admin re-syncs template id 1 with `{"strategy": "merge"}`
- THEN the compulsory "Company News" widget MUST be restored to carol's copy at the template's position

#### Scenario: Compulsory widget position aligned under both strategies

- GIVEN template id 1 has a compulsory widget the admin has repositioned
- AND user "dave" has a copy where that compulsory widget is at the old position
- WHEN the admin re-syncs template id 1 (with either `overwrite` or `merge`)
- THEN the compulsory widget on dave's copy MUST match the template's position and flags

### Requirement: REQ-RESYNC-005 Re-sync is idempotent, audited, async-capable, and notifies users

A real (non-dry-run) re-sync MUST be idempotent — applying the same plan twice yields the same end state, and re-syncing an unchanged template is a no-op. Each per-copy apply MUST be transactional (partial placement failure rolls that copy back). Every real run MUST write an audit record (acting admin, template id, strategy, affected-copy count, timestamp) and MUST notify each affected user that an administrator updated their dashboard. For large target groups the apply MUST run asynchronously via `TemplateResyncJob` so the request returns promptly.

#### Scenario: Re-sync is idempotent

- GIVEN the admin re-synced template id 1 with `{"strategy": "overwrite"}` and the template has not changed
- WHEN the admin runs the same re-sync again
- THEN the resulting copies MUST be identical to the first run (no additional changes)
- AND the operation MUST NOT error

#### Scenario: Audit record is written on a real run

- GIVEN admin "admin1" re-syncs template id 1 with `{"strategy": "merge", "dryRun": false}` affecting 12 copies
- THEN the system MUST write an audit record capturing the acting admin, template id 1, strategy `merge`, an affected count of 12, and a timestamp

#### Scenario: Affected users are notified

- GIVEN a real re-sync of template id 1 modifies user "erin"'s copy
- WHEN the re-sync completes
- THEN erin MUST receive a notification that an administrator updated her dashboard
- AND the notification MUST be dispatched via the canonical `x-openregister-notifications` dialect when OpenRegister is present, otherwise via Nextcloud `INotification`

#### Scenario: Large groups apply asynchronously

- GIVEN admin template id 1 has been provisioned to 800 users
- WHEN the admin triggers a real re-sync
- THEN the system MUST enqueue `TemplateResyncJob` and return a prompt accepted response
- AND the job MUST apply the plan per copy and notify each affected user on completion

### Requirement: REQ-TMPL-018 Templates that ship with LaunchPad

LaunchPad MUST ship ready-made admin templates as data, one file per template at `data/templates/<id>.json`. A definition holds `templateId`, an integer `templateVersion`, a `language`, and one `dashboard` in the shape an export writes to `dashboards/<uuid>.json` (REQ-EXIM-001). The list of shipped ids is fixed in `ShippedTemplateService::SHIPPED_IDS`.

An administrator MUST be able to add a shipped template as an admin template from the Templates page (`POST /api/admin/templates/shipped/{id}/install`) and from the command line (REQ-CLI-012). Installing MUST go through the dashboard importer (REQ-EXIM-004), so a shipped template and an uploaded archive take one path. The installed template MUST keep every widget's configuration and its `isCompulsory` flag (REQ-EXIM-012).

Installing MUST NOT hand the template to anybody on its own. The definition ships with no target groups and is not the default. The administrator chooses the groups, or makes it the default, with the install options or afterwards on the Templates page (REQ-TMPL-003).

LaunchPad MUST remember the install per template: app config `shipped_template_<id>` holds the UUID and `shipped_template_version_<id>` the version. A second install MUST add nothing unless forced. A forced install MUST add a fresh copy and MUST leave the earlier one in place, because dashboards made from it point at it. Bringing an installed template to a newer shipped version is not a forced install: that is the update of REQ-TMPL-020, which keeps the template and its copies. When the recorded template was deleted, the shipped template MUST count as not installed.

A definition that is missing or malformed MUST fail the install with an error. It MUST NOT install an empty template.

The listing MUST name, per template, the Nextcloud dashboard widgets it shows that no app on the instance registers (`missingWidgets`). Those widgets are still placed, so the template has one shape on every instance.

The first shipped template is `mijn-werkdag`, a start page for a municipal employee, in Dutch. A shipped template MUST render as installed, with no further setting: it MUST NOT proxy a Nextcloud dashboard widget that has no items API, because LaunchPad paints those only when the legacy widget bridge is switched on (off by default), and every field its lists name MUST exist in the schema they read. `mijn-werkdag` holds a header, the "First today" list across apps (`attention-feed`, since template version 2), the employee's dossiq cases past their deadline, the employee's open dossiq cases, the employee's open pipelinq tickets ("Mijn tickets": `assignee` is the employee, `status` one of `new`, `in_progress`, `awaiting_customer`, by `slaDeadline`; since version 3), the decidiq decisions open for voting ("Wacht op uw stem": `lifecycle` is `voting`, by `submittedAt`; since version 3) and recent activity. The header and the "First today" list are compulsory. Its permission level is `add_only`. Every list in it sets `hideWhenUnavailable` (REQ-TMPL-022), so on an instance without pipelinq or decidiq those lists are not shown. A filter value that is a list of values means any of them and is sent as `status[0]=..&status[1]=..`, which OpenRegister honours (measured on 5 October 2026); every such value MUST be one the schema's enum names (the renders-as-installed test holds them against `tests/fixtures/registers`).

#### Scenario: An administrator adds the shipped template and gives it to a group
- GIVEN LaunchPad ships the template `mijn-werkdag` and it is not installed
- WHEN an administrator adds it from the Templates page, then edits it and picks the group "medewerkers"
- THEN the template list MUST show "Mijn werkdag" with the group "medewerkers"
- AND a member of "medewerkers" who opens LaunchPad for the first time MUST get a dashboard made from it, with the header and the "First today" list marked compulsory

#### Scenario: Installing twice adds one template
- GIVEN `mijn-werkdag` is installed
- WHEN an administrator installs it again without forcing
- THEN no second template MUST be added
- AND the response MUST say it was already installed and name the same UUID

#### Scenario: A template deleted by the administrator can be added again
- GIVEN `mijn-werkdag` was installed and the administrator deleted that template
- WHEN the administrator installs it again
- THEN a new template MUST be added without forcing

#### Scenario: A broken definition fails loudly
- GIVEN the file for a shipped template is missing or has no widgets
- WHEN an administrator installs it
- THEN the install MUST fail with an error that names the file
- AND no template MUST be added

@e2e exclude A packaging fault cannot be staged in a browser: pinned by ShippedTemplateServiceTest::testAMalformedDefinitionFails.

#### Scenario: The listing names widgets no app registers here
- GIVEN no app on the instance registers the `activity` widget
- WHEN an administrator lists the shipped templates
- THEN `mijn-werkdag` MUST list `activity` under `missingWidgets`

#### Scenario: The shipped template renders as installed
- GIVEN the shipped definition `data/templates/mijn-werkdag.json` and an instance with dossiq and default LaunchPad settings
- WHEN a member opens the dashboard made from it
- THEN no widget MUST show "This widget can only be shown on the Nextcloud dashboard itself." or a raw widget id as its heading
- AND the "Termijn" column of both case lists MUST show each case's deadline

@e2e exclude covered by ShippedTemplateServiceTest::testAShippedTemplateRendersAsInstalled (phpunit)

#### Scenario: Every widget in the shipped template is one LaunchPad can place
- GIVEN the shipped definition `data/templates/mijn-werkdag.json`
- WHEN its widgets are read
- THEN every `widgetId` MUST be on LaunchPad's own widget type list (`lib/widget-types.json`)
- AND no two widgets MUST share a grid cell
- AND every widget MUST fit inside the template's grid columns

@e2e exclude A check on shipped data, not a browser behaviour: pinned by ShippedTemplateServiceTest::testTheShippedDefinitionIsWellFormed.

#### Scenario: The version 3 lists name only fields and values their schemas have
- GIVEN the shipped definition and the copies of pipelinq's `ticket` and decidiq's `decision` schemas in `tests/fixtures/registers`
- WHEN the lists "Mijn tickets" and "Wacht op uw stem" are read
- THEN every column, sort field and filter field MUST exist in its schema
- AND every `status` and `lifecycle` value MUST be one the schema's enum names
- AND both lists MUST set `hideWhenUnavailable`

@e2e exclude A check on shipped data against copied schemas: pinned by ShippedTemplateServiceTest::testAShippedTemplateRendersAsInstalled. pipelinq and decidiq are not on the e2e instance.

### Requirement: REQ-TMPL-019 A member is shown their template on the first visit

> NOTE: Superseded by `openspec/changes/organisation-default-is-a-normal-dashboard`: an admin template is no longer served as a live dashboard and REQ-TMPL-005 is removed (see Removed requirements). The code anchors below still point here until that requirement is retired in its own change.

A user who owns no personal dashboard and has no chosen start dashboard (`default_dashboard_uuid` naming a dashboard
they can still see) MUST be shown the admin template that applies to them (REQ-TMPL-005: a template that targets one of
their groups, else the default template). Both resolution chains MUST do this at the same place, directly after the
start-dashboard step and before any group dashboard: the page shell's chain (REQ-DASH-018, step 1b) and
`GET /api/dashboard` (REQ-DASH-009).

Precedence:

- A template that targets one of the user's groups MUST outrank every group dashboard, the user's own group's default
  included.
- The default template MUST outrank the dashboards of the `default` group (everyone), including the start page
  Vandaag. It MUST step aside for a default dashboard of the user's own primary group, which is the more specific of
  the two.

What the user gets:

- With personal dashboards allowed (`allowUserDashboards`), the user MUST receive a personal copy (REQ-TMPL-005), once.
  The copy MUST be stored as their start dashboard (`default_dashboard_uuid`), so later visits resolve it through step
  1 of REQ-DASH-018. The person can change it with Set as default.
- With personal dashboards off, no copy MUST be made (REQ-ASET-003). The template itself MUST be shown, view only. Its
  compulsory flags have no effect then, because nothing can be removed.

A user who owns a personal dashboard, or has a chosen start dashboard, MUST NOT be affected by this requirement. Which
dashboard the user looked at last MUST NOT count.

There is no migration of the last-used dashboard: a member whose copy was only stored as their last-used dashboard
before this rule lands on their group default or Vandaag until they choose Set as default.

#### Scenario: A new member sees the template, although a dashboard for everyone exists

- **GIVEN** the instance has the start page Vandaag for everyone and personal dashboards are allowed
- **AND** the template "Mijn werkdag" targets the group "behandelaars"
- **AND** Sanne is in "behandelaars" and has never opened launchpad
- **WHEN** Sanne opens launchpad
- **THEN** she MUST see "Mijn werkdag", as a personal copy with the template's compulsory widgets
- **AND** her `default_dashboard_uuid` MUST name that copy, and a second visit MUST show the same copy without making
  another

#### Scenario: Without any other dashboard the page still shows the template

- **GIVEN** no group dashboard exists and the template targets Sanne's group
- **WHEN** Sanne opens launchpad for the first time
- **THEN** she MUST see the template's dashboard and MUST NOT see "No dashboards available"

@e2e exclude needs an instance with no group dashboard at all, and the e2e instance is shared with other suites' fixtures; pinned by tests/Unit/Service/DashboardServiceTemplateRungTest.php::testWithNoOtherDashboardThePageStillShowsTheTemplate

#### Scenario: The default template replaces the dashboard for everyone

- **GIVEN** the start page Vandaag exists for everyone and a default template exists
- **AND** Mark is in no group that a template targets and his primary group has no default dashboard
- **WHEN** Mark opens launchpad for the first time
- **THEN** he MUST get the default template, not Vandaag

#### Scenario: Personal dashboards off

- **GIVEN** personal dashboards are off and the template targets Sanne's group
- **WHEN** Sanne opens launchpad for the first time
- **THEN** she MUST see the template itself, view only, and no personal dashboard MUST be created for her

#### Scenario: People already using LaunchPad are left alone

- **GIVEN** Pieter owns a personal dashboard, and Lotte chose a group dashboard as her start dashboard
- **AND** a template now targets a group both are in
- **WHEN** each opens launchpad
- **THEN** neither MUST be moved to the template and no copy MUST be made for them

### Requirement: REQ-TMPL-020 Updating an installed shipped template in place

When LaunchPad ships a higher `templateVersion` of a template than the one installed (`shipped_template_version_<id>`), an administrator MUST be able to bring the installed template to that version with one action: the "Update to version N" button on the Templates page (`POST /api/admin/templates/shipped/{id}/update`) or `occ launchpad:template:install <id> --update` (REQ-CLI-012). The listing (REQ-TMPL-018) MUST say so per template with `updateAvailable`.

The update MUST keep the installed template: its id, UUID, name, description, target groups, default flag and permission level stay as they are. It MUST replace the template's widgets with the shipped version's. A widget an administrator added to the installed template by hand, or changed there, is replaced with it.

**A widget in both versions keeps its row.** A member's copy remembers, per widget, the id of the template widget it came from, and re-sync matches on that id (REQ-RESYNC-003). A definition carries no key per widget, so the update pairs the installed widgets with the new ones in three passes, each over what the pass before left:

1. every field a definition sets is equal: the widget is unchanged and is not written;
2. same widget type, same proxied Nextcloud widget and same title: the row is kept and changed;
3. same widget type, when exactly one such widget is left on each side: the row is kept and changed.

What is then left of the new version is added. What is left of the installed template is removed. Settings (`content`, `styleConfig`) are compared as data, so the same settings in another key order are unchanged.

**Members' copies follow.** After the template is written, the update MUST re-sync the copies with the `merge` strategy (REQ-RESYNC-001, -003, -004). So a compulsory widget the new version adds arrives in every copy, a widget the new version drops leaves every copy, and a widget a member added to their own copy stays. As with every merge re-sync, a template widget a member moved or changed is set back to the template's, and a template widget a member removed comes back. More than 50 copies are re-synced in the background (REQ-RESYNC-005). With personal dashboards off there are no copies: members see the template itself (REQ-TMPL-019), so they see the new version at once.

**Never silently.** The result MUST name every widget added, removed and changed, the number unchanged and the number of members' copies. A dry run (`dryRun=true`, `--dry-run`) MUST return the same lists and MUST write nothing: no widget, no version, no copy. The Templates page MUST show the dry run and ask for confirmation before it updates.

The widgets of the template MUST be written in one transaction. When a write fails, nothing MUST be kept and the recorded version MUST stay, so the next run tries again. The recorded version MUST be raised only after the widgets are written.

When the installed version is the shipped one or newer, the update MUST change nothing and MUST say so (`upToDate`). When the template is not installed, the endpoint MUST answer 409 and the command MUST exit 1; an unknown id answers 404.

#### Scenario: An administrator updates the installed template from the Templates page
- GIVEN `mijn-werkdag` is installed at version 2, targets the group "behandelaars", and LaunchPad ships version 3
- WHEN the administrator presses "Update to version 3" on the Templates page
- THEN a dialog MUST list the widgets that are added, removed and changed, and the number of members with a copy
- AND nothing MUST be written until the administrator confirms
- WHEN the administrator confirms
- THEN the same template MUST hold version 3's widgets, still target "behandelaars", and the button MUST be gone

#### Scenario: A member's copy follows and keeps what the member added
- GIVEN Pieter has a copy of the installed template and added a widget of his own to it
- WHEN the administrator updates the template to a version that adds a compulsory widget and drops another widget
- THEN Pieter's copy MUST hold the new compulsory widget
- AND the dropped widget MUST be gone from his copy
- AND the widget Pieter added MUST still be there

#### Scenario: A dry run writes nothing
- GIVEN `mijn-werkdag` is installed at an older version
- WHEN an administrator asks for the update with `dryRun`
- THEN the answer MUST list the widgets added, removed and changed
- AND the template, the recorded version and every copy MUST be as before

Pinned by ShippedTemplateUpdateServiceTest::testADryRunWritesNothing and, on a real instance, by tests/e2e/shipped-template-update.spec.ts (the recorded version is lowered through the app-config API, so the dry run's lists are empty there).

#### Scenario: A widget in both versions keeps its row
- GIVEN the installed template and the new version both hold the list "Mijn zaken", with other settings
- WHEN the template is updated
- THEN the list's row MUST keep its id and carry the new settings

#### Scenario: Nothing to do
- GIVEN the installed version is the version LaunchPad ships
- WHEN an administrator asks for the update
- THEN nothing MUST be written and the answer MUST say the template is up to date

Pinned by ShippedTemplateUpdateServiceTest::testAMembersCopyFollowsAndKeepsTheirOwnWidget (second run), TemplateInstallCommandTest::testAnUpToDateTemplateSaysSoAndExitsZero and tests/e2e/shipped-template-update.spec.ts.

#### Scenario: A failed write keeps the recorded version
- GIVEN the database refuses a write halfway through the update
- THEN the update MUST fail with an error, roll back, and leave the recorded version unchanged

@e2e exclude A database fault cannot be staged in a browser. Pinned by ShippedTemplateUpdateServiceTest::testAFailedWriteKeepsTheRecordedVersion.

### Requirement: REQ-TMPL-025 Use this template makes a normal dashboard

The system SHALL offer, in More's Dashboards column beside New dashboard and under the same rule, "New from a
template", which lists the templates the gallery offers the person (REQ-TMPL-018). "Use this template" SHALL create a
normal personal dashboard from the chosen template, named after it, with its widgets, and open it. A template SHALL
never be served as a live dashboard.

#### Scenario: A member of a targeted group starts from the template

- GIVEN an admin template "Mijn werkdag" targeting group `werkdag`
- AND personal dashboards are allowed
- WHEN a member of `werkdag` chooses New from a template and then Use this template on "Mijn werkdag"
- THEN a personal dashboard "Mijn werkdag" owned by the member, with the template's widgets, opens
- AND the template itself is unchanged

#### Scenario: Someone outside the group is not offered the template

- GIVEN an admin template targeting group `werkdag`
- WHEN someone outside `werkdag` opens New from a template
- THEN the template is not listed
- AND forking it by uuid answers 404

#### Scenario: Opening Launchpad makes no copy

- GIVEN an admin template targeting group `werkdag`
- WHEN a new member of `werkdag` opens Launchpad
- THEN no dashboard is made from the template

### Requirement: REQ-TMPL-022 A list on a register that is not here is hidden

An object-list widget whose configuration sets `hideWhenUnavailable: true` MUST NOT be shown to a viewer when OpenRegister answers 404 for its register or schema (`GET /apps/openregister/api/objects/{register}/{schema}?_limit=1`): the app that owns the register is not installed, so the list has nothing to say and would otherwise show "Could not load these records" under its title to every employee. The page asks once per source and remembers the answer for the page's life.

Only a 404 hides. Any other failure (403, 500, no network) MUST leave the list on the page with its own error line, because that is a fault someone has to see. In edit mode the list MUST stay on the page, so whoever edits the dashboard sees it is there.

A list without the flag behaves as before. The flag is data in the widget's `content`, so a template written by hand can set it too. Every list in a shipped template MUST set it.

LaunchPad does not know on the server which registers an instance has. So the listing of shipped templates and `occ launchpad:template:install` MUST name the registers a template's lists read (`registers`), and say that a list whose register is not here is hidden, instead of claiming which ones are missing.

#### Scenario: An employee on an instance without pipelinq does not see the ticket list
- GIVEN the instance has dossiq and not pipelinq, and the template `mijn-werkdag` version 3 reaches Pieter
- WHEN Pieter opens LaunchPad
- THEN he MUST see "Mijn zaken" and MUST NOT see "Mijn tickets" nor "Could not load these records"

#### Scenario: A list whose source could not be asked still shows
- GIVEN OpenRegister answers 500 for a list's register
- WHEN the page is shown
- THEN the list MUST be on the page, with its own error line

#### Scenario: In edit mode the list is there
- GIVEN a list is hidden for Pieter because its register is not here
- WHEN Pieter enters edit mode
- THEN the list MUST be on the page

#### Scenario: The row closes up around a hidden widget
- GIVEN the KPI cards "Omgevingen" (stackiq, `hideWhenUnavailable`) and "Leads" share a row side by side
- AND OpenRegister answers 404 for stackiq's register
- WHEN the page is shown outside edit mode
- THEN "Leads" MUST widen to the row's full width instead of sitting beside an empty cell
- AND the stored placements MUST NOT change

@e2e exclude Layout arithmetic on the viewer's placements, pinned by ViewsHideUnavailableSource.spec.js and unavailableNcWidgets.spec.js (withoutClosingUp); the same close-up as REQ-WDG-074.

### Requirement: REQ-TMPL-022a The source question of the first dashboard is asked at boot

The page SHALL ask whether each hideable source (REQ-TMPL-022) of the dashboard
it carries in its initial state is on the instance when the app boots, before
the dashboard view renders, once per source. The view SHALL use that answer
and SHALL NOT ask a second time.

#### Scenario: A board with a hideable list

- **GIVEN** the reader's start board holds an object-list with `hideWhenUnavailable: true` on dossiq/case
- **WHEN** the page loads
- **THEN** the question for dossiq/case leaves with the app's boot, the list still shows only after the answer, and no second question is sent

@e2e exclude covered by src/services/__tests__/sourceAvailability.spec.js (asks once per hideable source of the carried dashboard, shares its answer with the view, which asks no second time) and src/views/__tests__/ViewsHideUnavailableSource.spec.js (keeps a hideable list in its placeholder until OpenRegister answered) (vitest)

### Requirement: REQ-TMPL-022b A hideable widget reads beside the source question

A widget that hides when its source is not here (REQ-TMPL-022) SHALL be
created and SHALL start its own reads while the page's question about its
source is still out, and SHALL keep its placeholder until both its first
content and the answer are in. When the answer is a 404 the widget SHALL be
hidden without ever having shown its content or its error.

#### Scenario: A board with a hideable list on an instance with the source

- **GIVEN** the reader's board holds an object-list with `hideWhenUnavailable: true` on dossiq/case and dossiq is installed
- **WHEN** the page loads
- **THEN** the list's own reads leave beside the source question, not after its answer
- **AND** the list shows once its rows and the answer are in

@e2e exclude covered by src/components/__tests__/WidgetWrapper.spec.js (creates the widget while its source is being asked for, so it reads beside the question; keeps the placeholder until the answer is in) and src/views/__tests__/ViewsHideUnavailableSource.spec.js (shows the list once dossiq answers that it is here, with one question only) (vitest)

#### Scenario: The source is not here

- **GIVEN** the same board on an instance without dossiq
- **WHEN** the page loads
- **THEN** the list never shows its rows or its error line, and is hidden once the answer is in

@e2e exclude covered by src/views/__tests__/ViewsHideUnavailableSource.spec.js (holds the list in its placeholder while dossiq is asked, then leaves it out on the 404) and src/components/__tests__/WidgetWrapper.spec.js (keeps the placeholder until the answer is in, even when the content has loaded) (vitest)

### Requirement: REQ-TMPL-022c The page answers a source whose register does not exist

When the page carries a dashboard (REQ-TMPL-022a), it SHALL carry the answer
"not here" for each hideable source (REQ-TMPL-022) whose register does not
exist on the instance, looked up without rights or organisation filters, and
the browser SHALL NOT ask OpenRegister about that source. The page SHALL NOT
answer a source whose register exists: the browser asks about it as before,
because whether OpenRegister answers 404 for it depends on the reader and the
schema. When the lookup fails for any other reason, or OpenRegister is not
there, the page SHALL answer nothing and the browser asks.

#### Scenario: A board with a list on an app that is not installed

- **GIVEN** the instance has dossiq and not decidiq, and the reader's start board holds hideable lists on dossiq/case and decidiq/decision
- **WHEN** the page loads
- **THEN** the page carries "not here" for decidiq/decision and the list on it is not shown
- **AND** no request for decidiq/decision is sent
- **AND** the question for dossiq/case is asked at boot as before

@e2e exclude covered by HideableSourceAnswersTest::testAnAbsentRegisterIsAnsweredAndAPresentOneIsLeftToTheBrowser (phpunit), src/services/__tests__/sourceAvailability.spec.js (asks nothing for a source the page answered as not here, asks once per hideable source of the carried dashboard) and src/views/__tests__/ViewsHideUnavailableSource.spec.js (leaves out the list OpenRegister answered 404 for) (vitest)

### Requirement: REQ-TMPL-023 A refused delete of a compulsory widget says why

On a copy made from an admin template whose permission level is not `full`, the widget's own menu MUST NOT offer "Remove widget" for a compulsory widget, and the right-click menu MUST NOT offer "Remove" for it. Nothing is sent and the page does not change; the server would answer 403 (REQ-TMPL-006). When a delete of a compulsory widget is still asked for (the page's `removeWidget`), the page MUST say that the widget is part of the start page the administrator set for their group and cannot be removed, naming the widget by its title, and MUST NOT send the delete.

**Why.** The entry was offered and did nothing: no request, no message, the widget stayed after a reload (#780). The widget menu is LaunchPad's own now (WidgetEditMenu, #1794) and withholds the entry, as the right-click menu does.

#### Scenario: Remove widget on a compulsory widget
- GIVEN Pieter's copy of "Mijn werkdag" holds the compulsory list "Vandaag eerst"
- WHEN he opens edit mode and opens the widget menu on it
- THEN the menu MUST NOT offer "Remove widget"
- AND no request MUST be sent and the widget MUST stay

#### Scenario: A widget that is not compulsory is deleted as before
- GIVEN Pieter's copy also holds "Mijn zaken", not compulsory
- WHEN he chooses "Remove widget" on it
- THEN it MUST be removed as before, with no message

### Requirement: REQ-RESYNC-006 Add-only strategy adds new template widgets and changes nothing else

`POST /api/admin/templates/{id}/resync` SHALL accept `strategy: "add_only"`. Under it, each copy SHALL gain the
template placements it does not have yet, at the first free spot, and nothing else SHALL change: no placement is moved,
resized, updated or removed, also when the template removed it. Compulsory widgets SHALL still be reconciled as
REQ-RESYNC-004 says. The dry run SHALL report the same plan without writing.

#### Scenario: Two new widgets reach every copy

- **GIVEN** 212 copies of template "Intranet medewerkers" at version 13
- **AND** version 14 added Leesbevestiging and Verjaardagen and removed Oud nieuws
- **WHEN** the admin re-syncs with `{"strategy": "add_only"}`
- **THEN** every copy gains Leesbevestiging and Verjaardagen
- **AND** Oud nieuws stays on every copy that had it, and no other placement moves

### Requirement: REQ-RESYNC-007 Merge leaves a widget where the person put it

Under `strategy: "merge"`, a template placement that the copy's owner moved or resized after provisioning SHALL keep
the owner's position and size; the template's other changes to it (title, configuration) SHALL still apply. A
placement the owner did not touch SHALL follow the template as REQ-RESYNC-003 says.

#### Scenario: Alice moved the news widget

- **GIVEN** alice moved the template's "Nieuws" widget to the top of her copy
- **AND** the admin changed the template's "Nieuws" feed and moved it down
- **WHEN** the admin re-syncs with `{"strategy": "merge"}`
- **THEN** alice's "Nieuws" stays at the top and reads the new feed

### Requirement: REQ-RESYNC-008 The rollout window says what will happen

"Push changes" on a template (board LpAdminTemplates) SHALL open a window that names the template, its version and the
number of copies, and SHALL state from a dry run which widgets the template gained and lost since the copies were last
synced. It SHALL offer "How to update?" with three choices, each with its consequence: Only add new widgets (nothing
disappears; personal layout stays; `add_only`), Keep personal changes (the template wins, except what someone moved or
added themselves; `merge`), Replace everything with the template (personal changes are lost; `overwrite`). It SHALL say
how many people changed their copy, and SHALL name the number of dashboards on the confirm button ("Push to 212
dashboards"). Only Keep personal changes is preselected.

#### Scenario: The admin opens the rollout window

- **GIVEN** template "Intranet medewerkers" version 14 with 212 copies, 38 changed by their owners
- **WHEN** the admin chooses Push changes
- **THEN** the window says the template gained Leesbevestiging and Verjaardagen and lost Oud nieuws
- **AND** it offers the three choices with Keep personal changes selected, says 38 people changed their dashboard, and the button reads "Push to 212 dashboards"

### Requirement: REQ-TMPL-031 A chart, meter or object table of a missing app hides

A `chart`, `gauge` or `object-table` placement with `hideWhenUnavailable: true` SHALL hide when its register is not on
the instance, as an `object-list` or `stat` does (REQ-TMPL-022). A chart's source is its `dataSource`; a meter's is its
`source`, or the source of its first segment; an object table's is its `source`. The page's server answer
(REQ-TMPL-022c) SHALL read the same source.

#### Scenario: Commercieel on an instance without shillinq
- GIVEN the `commercieel` template installed where pipelinq is and shillinq is not
- WHEN a member of `conduction-medewerkers` opens Commercieel
- THEN the revenue chart, the overdue invoices table, the invoice figures and the meter are not shown
- AND the pipeline figures, the pipeline per stage and the lead tables are shown

@e2e exclude Needs an instance without shillinq; pinned by sourceAvailability.spec.js and HideableSourceAnswersTest.

### Requirement: REQ-TMPL-032 The shipped template `commercieel` follows board conduction/LpCommercial
LaunchPad SHALL ship a template `commercieel` (Dutch, with English texts) that reproduces board
`conduction/LpCommercial` from configuration only, over pipelinq and shillinq. Like every shipped template it
targets nobody in its definition; it is installed for group `conduction-medewerkers` (`--group`), never as default. Every widget except the title SHALL hide when its app is
missing, and no block SHALL show made-up numbers.

#### Scenario: What the page holds
- GIVEN the template's definition
- THEN it holds a title with a sentence of counts, four figures (Omzet deze maand, Openstaande facturen, Pijplijnwaarde, Gewonnen), the meter Prognose tegenover doel, the charts Omzet per maand and Pijplijn per fase, and the tables Facturen te laat, Grootste open leads and Gewonnen en verloren

@e2e exclude Definition only; pinned by ShippedTemplateServiceTest.

#### Scenario: The sales lead opens Commercieel
- GIVEN pipelinq and shillinq with the `conduction` example sets, and the template installed
- WHEN a member of `conduction-medewerkers` opens Commercieel and chooses Kwartaal
- THEN Gewonnen and the table Gewonnen en verloren follow the quarter
- AND Pijplijn per fase shows each stage's open value with a darker bar weighted by the stage's chance

@e2e exclude Needs pipelinq and shillinq data on the instance; pinned by ShippedTemplateServiceTest.

#### Scenario: Won and lost leads count by the day they closed
- GIVEN a lead won in the quarter and moved to another stage afterwards
- WHEN a member of `conduction-medewerkers` opens Commercieel and chooses Kwartaal
- THEN Gewonnen counts the lead by its `wonAt`
- AND the table Gewonnen en verloren orders and dates its rows by `closedAt`

@e2e exclude Needs pipelinq data on the instance; pinned by ShippedTemplateServiceTest.

## Removed requirements

- **Template Distribution on First Access (REQ-TMPL-005).** Opening Launchpad never makes a copy of a template.
  `TemplateService::getApplicableTemplate()` is gone; the first-access scenarios (default template, group-targeted
  template, not in any target group, already distributed, several templates match) describe behaviour that no longer
  exists. A member starts from a template through New from a template (REQ-TMPL-025, "Opening Launchpad makes no
  copy"), and what opens first is the organisation or group default dashboard. Copies made earlier stay the members'
  own dashboards. Decided in `openspec/changes/organisation-default-is-a-normal-dashboard`.
- **One rule picks the template when several target the same group (REQ-TMPL-021).** No template is picked for a
  visit any more, so the scenarios "The oldest hand-made template wins", "After a forced install the recorded copy
  wins" and "A shipped template goes before a hand-made one" are removed. Several templates for one group are all
  offered in the gallery (REQ-TMPL-018).

## Non-Functional Requirements

- **Performance**: Template distribution (copying placements) MUST complete within 2 seconds per user, even for templates with 20+ widget placements. The first-access check MUST add no more than 200ms to the initial dashboard load. `GET /api/templates/gallery` MUST return within 500ms even with 100+ templates; the gallery list SHOULD NOT fetch widget placements (use `WidgetPlacementMapper::countByDashboardId()` for the count, not `findByDashboardId()`).
- **Data integrity**: Template copies MUST be atomic -- if any placement fails to copy, the entire copy operation MUST be rolled back. The single-default invariant MUST be enforced at the database/service level. Save-as-template (REQ-TMPL-015) deep-copy MUST also be atomic — if placement copy fails, the entire operation MUST be rolled back.
- **Scalability**: Template distribution MUST work efficiently for organizations with 1000+ users. The system SHOULD NOT eagerly copy templates to all users; copies MUST be created on-demand at first access.
- **Security**: Only Nextcloud admin users MUST be able to create, update, or delete templates. Only dashboard owners can call `POST /api/dashboards/{uuid}/save-as-template`. Only admins can call `POST /api/admin/templates/{uuid}/preview-image`. Group membership checks MUST use Nextcloud's `IGroupManager` API.
- **Storage**: Preview images MUST be stored using the existing resource-uploads pipeline (same MIME validation, SVG sanitisation, 5 MB cap as `POST /api/resources`).
- **Localization**: Admin template management UI labels and error messages MUST support English and Dutch.

### Current Implementation Status

**Fully implemented:**
- REQ-TMPL-001 (Create Admin Template): `AdminTemplateService::createTemplate()` in `lib/Service/AdminTemplateService.php` creates dashboards with `type: "admin_template"`, `userId: null`, default `gridColumns: 12`. Default clearing via `clearDefaultTemplates()` is implemented.
- REQ-TMPL-002 (List Admin Templates): `AdminTemplateService::listTemplates()` calls `DashboardMapper::findAdminTemplates()`.
- REQ-TMPL-003 (Update Admin Template): `AdminTemplateService::updateTemplate()` with `applyTemplateUpdates()` handles name, description, targetGroups, permissionLevel, isDefault, gridColumns.
- REQ-TMPL-004 (Delete Admin Template): `AdminTemplateService::deleteTemplate()` deletes placements first via `placementMapper->deleteByDashboardId()`, then deletes the template.
- REQ-TMPL-005 (Template Distribution), REMOVED: opening Launchpad no longer copies a template (`DashboardService::tryCreateFromTemplate()` only provisions a personal dashboard from role defaults). A member starts from a template through the gallery (REQ-TMPL-025). `TemplateService::createDashboardFromTemplate()` still copies a template's placements and has no caller in `lib/`; removing it is a separate change.
- REQ-TMPL-006 (Template Copy Independence): Copies are independent -- `buildDashboardFromTemplate()` creates a new Dashboard entity, `copyTemplatePlacements()` creates new WidgetPlacement entities.
- REQ-TMPL-007 (Template Widget Management): Templates share the same widget placement API as regular dashboards.
- REQ-TMPL-008 (Only One Default): `clearDefaultTemplates()` on DashboardMapper ensures single default.
- REQ-TMPL-009 (Get Template with Placements): `AdminTemplateService::getTemplateWithPlacements()` returns template + placements.
- REQ-TMPL-014 (Gallery endpoint): `AdminTemplateService::getGallery()` + `TemplateController::gallery()` expose `GET /api/templates/gallery`. Backed by `DashboardMapper::findAllTemplatesForGallery()` and the composite `(type, template_category)` index added in `Version001012Date20260503000000`.
- REQ-TMPL-015 (Save-as-template): `AdminTemplateService::saveAsTemplate()` + `TemplateController::saveAsTemplate()` expose `POST /api/dashboards/{uuid}/save-as-template`. Owner-only, transactional, uses `WidgetPlacementMapper::cloneToDashboard()` for the deep copy.
- REQ-TMPL-016 (Metadata fields): `templateCategory`, `templateDescription`, `templatePreviewImage` columns added to `oc_launchpad_dashboards`; serialised via `Dashboard::jsonSerialize()`.
- REQ-TMPL-017 (Preview image upload): `AdminTemplateService::uploadPreviewImage()` + `AdminController::uploadTemplatePreviewImage()` expose `POST /api/admin/templates/{uuid}/preview-image`. Reuses `ResourceService::upload()` for storage.

**Not yet implemented:**
- REQ-TMPL-001 validation: No server-side validation for `permissionLevel` values.
- REQ-TMPL-002 widget_count: Template list response does NOT include a widget placement count.
- REQ-TMPL-011 group fetching: `AdminSettings.vue` group selector has `availableGroups` hardcoded to empty array.

### Standards & References
- Nextcloud Group API: `OCP\IGroupManager::getUserGroupIds()`
- Nextcloud User API: `OCP\IUserManager::get()`
- WCAG 2.1 AA for the admin template management UI (modal dialogs, form fields)
- WAI-ARIA: Modal dialog accessibility via `NcModal` component
