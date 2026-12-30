# dashboard-talk-leaf Specification

## Purpose
TBD - created by archiving change openregister-leaf-integrations. Update Purpose after archive.

## Requirements

### Requirement: REQ-LEAF-001 Talk leaf declared on the Dashboard schema via register.d overlay

The talk leaf MUST be declared declaratively, not in code. A new overlay file `lib/Settings/register.d/dashboard-talk-leaf.json` MUST add `configuration.linkedTypes: ["talk"]` to the `Dashboard` schema, following the established fleet overlay shape (`components.schemas.Dashboard.configuration.linkedTypes`, as in larpingapp's `register.d/player-to-contacts-leaf.json`). The base `launchpad_register.json` MUST NOT be edited for this; the overlay is the single source of the declaration.

#### Scenario: Overlay declares the leaf

- **GIVEN** the app is installed or upgraded with the overlay file present
- **WHEN** the register/schema import runs
- **THEN** the imported `Dashboard` schema MUST carry `configuration.linkedTypes` containing exactly `"talk"`
- **AND** no other leaf type MUST be declared by launchpad

@e2e exclude covered by tests/Unit/Settings/DashboardTalkLeafDeclarationTest.php::testTheOverlayDeclaresExactlyTheTalkLeaf (phpunit: the overlay's Dashboard schema declares exactly ["talk"] and no other register.d file declares linkedTypes) and tests/Unit/Repair/ImportLaunchpadRegisterTest.php::testTheShippedDashboardSchemaDeclaresTheTalkLeaf (phpunit; the imported Dashboard schema carries linkedTypes equal to exactly ["talk"])

#### Scenario: Base register file untouched

- **GIVEN** the change is implemented
- **WHEN** `lib/Settings/launchpad_register.json` is inspected
- **THEN** it MUST contain no `linkedTypes` key — the declaration lives only in `register.d/dashboard-talk-leaf.json`

@e2e exclude covered by tests/Unit/Settings/DashboardTalkLeafDeclarationTest.php::testTheBaseRegisterDeclaresNoLinkedTypes (phpunit)

### Requirement: REQ-LEAF-002 The discussion is a widget on shared dashboards

The Talk discussion of a dashboard SHALL be a widget of type `discussion` ("Discussion", nl "Discussie"), placed, sized
and removed like any other widget. It SHALL be on no dashboard unless its owner adds it, and the page SHALL NOT render a
discussion panel of its own. The widget SHALL render the open dashboard's conversation through the Talk integration leaf
(integration `talk`, register `launchpad`, schema `dashboard`, the dashboard's uuid) only on a dashboard that is
genuinely collaborative: `type === 'group_shared'`, a dashboard shared with the reader, or the reader's own dashboard
with at least one share. On any other dashboard it SHALL say that a discussion needs a shared dashboard and SHALL NOT
request the leaf or create a Talk room. With the dashboard's conversation switched off in its Sharing tab (REQ-LEAF-006)
it SHALL say so instead of rendering the conversation.

#### Scenario: Group dashboard shows the discussion widget

- **GIVEN** a `group_shared` dashboard scoped to group `marketing` with a discussion widget placed on it
- **WHEN** a member of `marketing` opens that dashboard
- **THEN** the widget MUST render the dashboard's Talk conversation

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/DiscussionWidget.spec.js 'mounts the talk leaf on a group dashboard, keyed by the dashboard uuid' (vitest)

#### Scenario: Shared personal dashboard shows the discussion widget

- **GIVEN** a personal dashboard the owner has shared with user `alice`, with a discussion widget
- **WHEN** the owner or `alice` opens the dashboard
- **THEN** the widget MUST render the dashboard's Talk conversation

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/DiscussionWidget.spec.js "mounts on my dashboard once its shares are read, and asks nothing for someone else's" (vitest)

#### Scenario: Unshared personal dashboard explains instead

- **GIVEN** a personal dashboard with no shares and a discussion widget
- **WHEN** its owner opens it
- **THEN** the widget MUST say that a discussion needs a shared dashboard
- **AND** no Talk room MUST be created and the leaf MUST NOT be requested

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/DiscussionWidget.spec.js 'says a discussion needs a shared dashboard on my unshared dashboard, and mounts no leaf' (vitest)

#### Scenario: No panel without the widget

- **GIVEN** a shared dashboard without a discussion widget, with OpenRegister and Talk installed
- **WHEN** a reader opens it
- **THEN** no discussion MUST render above or in the grid

@e2e exclude covered by src/views/__tests__/ViewsTalkDisabled.spec.js 'shows no fixed discussion panel with Talk installed: the discussion is a widget' (vitest; a group dashboard without a discussion widget, OpenRegister and Talk installed)

#### Scenario: The picker offers the widget only with both apps

- **GIVEN** a viewer for whom Talk or OpenRegister is not enabled
- **WHEN** they open Add widget
- **THEN** the picker MUST NOT offer Discussion
- **AND** with both apps enabled it MUST offer it

@e2e exclude Needs Talk and OpenRegister on the instance; pinned by DiscussionWidget.spec.js, ViewsTalkDisabled.spec.js and FirstPaintPageTest.

### Requirement: REQ-LEAF-003 Discussion access follows the existing view guard

Access to a dashboard's discussion MUST be gated by the same authorization the dashboard itself uses: a user may see or join the discussion only if `PermissionService::canViewDashboard()` grants them view access to that dashboard. The leaf MUST NOT introduce a parallel ACL, and losing view access (share revoked via `DashboardShareApiController::destroy`/`revokeForRecipient`) MUST also end discussion access.

#### Scenario: Non-viewer cannot reach the discussion

- **GIVEN** a dashboard user `bob` has no view access to
- **WHEN** `bob` attempts to access that dashboard's Talk discussion
- **THEN** access MUST be denied with the same outcome as accessing the dashboard itself

@e2e exclude covered in part by tests/Unit/Service/PermissionServiceDiscussionAccessTest.php::testAUserWithoutAShareCannotViewTheDashboard and ::testARevokedShareEndsViewAccess (phpunit: `PermissionService::canViewDashboard()` refuses a user with no share, and a revoked share ends view access). Not covered: that the discussion itself is refused; no code under lib/ calls this guard for the discussion, whose reads follow the audience mirrored onto its OpenRegister object (DashboardDiscussionMirrorTest), so reaching the Talk room as bob needs Talk and OpenRegister on the instance

#### Scenario: The discussion object carries the dashboard's audience

- **GIVEN** `alice` shares her dashboard with user `bob` and group `finance`
- **WHEN** the share is saved
- **THEN** the dashboard's OpenRegister object MUST carry `audienceUsers: ["alice", "bob"]` and `audienceGroups: ["finance"]`
- **AND** the Dashboard schema's read rule MUST admit a reader only through those fields

@e2e exclude covered by DashboardDiscussionMirrorTest::testASharedDashboardGetsAnObjectWithItsAudience and ImportLaunchpadRegisterTest::testTheShippedDashboardSchemaReadsFollowTheAudience (phpunit)

#### Scenario: Revoking a share ends discussion access

- **GIVEN** `alice` had a share on a dashboard and participated in its discussion
- **WHEN** the owner revokes `alice`'s share
- **THEN** `alice` MUST no longer be able to access the dashboard's discussion surface through launchpad

@e2e exclude covered by DashboardDiscussionMirrorTest::testARevokedShareNarrowsTheObjectToTheOwner and ImportLaunchpadRegisterTest::testTheShippedDashboardSchemaReadsFollowTheAudience (phpunit; the object's audience loses the share, and the read rule admits only through the audience)

### Requirement: REQ-LEAF-004 Graceful degradation without Talk

When the Talk app or OpenRegister is not installed or is disabled, the leaf MUST degrade silently: the picker does not
offer the discussion widget, a placed one renders nothing and requests nothing, no error is logged per page view, and
every other dashboard function remains unaffected. LaunchPad MUST NOT hard-depend on Talk.

#### Scenario: Talk absent

- **GIVEN** an instance where Talk is not installed
- **WHEN** a user opens a `group_shared` dashboard that has a discussion widget
- **THEN** the dashboard MUST render fully with no discussion and no user-visible error

@e2e exclude Needs an instance without Talk; pinned by ViewsTalkDisabled.spec.js and DiscussionWidget.spec.js.

### Requirement: REQ-LEAF-005 No launchpad-side wrapper code

Launchpad MUST NOT add controllers, routes or services that proxy Talk or the leaf (ADR-022). Its server-side artifacts are the register.d overlay and the service that keeps a shared dashboard's OpenRegister object and its audience in step with the dashboard.

#### Scenario: No proxy endpoints appear

- **GIVEN** the change is implemented
- **WHEN** `appinfo/routes.php` and `lib/Controller/` are inspected
- **THEN** no new Talk- or discussion-related route or controller MUST exist

@e2e exclude covered by tests/Unit/Settings/DashboardTalkLeafDeclarationTest.php::testNoTalkOrDiscussionProxyExists (phpunit)

### Requirement: The conversation is switched on from the Sharing tab (REQ-LEAF-006)

The Sharing tab of a shared dashboard SHALL hold "Conversation beside this dashboard" with a switch "Show the conversation beside the dashboard". A dashboard that is not shared SHALL NOT show this part and SHALL say that the conversation appears once it is shared.

#### Scenario: A personal dashboard

- **GIVEN** My workspace is not shared
- **THEN** its Sharing tab says "This dashboard is yours alone. Share it with people or a group and the conversation appears here too."
