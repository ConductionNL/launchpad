# work-packages-widget Specification

## Purpose
A person's open OpenProject work packages, or one project's, on a dashboard.

## Requirements

### Requirement: The widget lists open work packages, due date first (REQ-WP-001)

The `work-packages` widget SHALL list the open work packages assigned to the viewer, sorted by due date, at most
`limit` (default 4, at most 25). Launchpad's backend SHALL read them through the official OpenProject integration with
the viewer's own token; no credential SHALL reach the browser or launchpad. Each work package SHALL show its subject as
a link into OpenProject that opens in a new tab, its project, its due date (overdue once passed) and its status.

#### Scenario: Pieter's work packages

- **GIVEN** Pieter has open work packages "Welstandsadvies verwerken" (In uitvoering, due today) and "Raming
  herinrichting Stadshaven" (Wacht op reactie, due Friday)
- **WHEN** he opens a dashboard with "My work packages"
- **THEN** both show, the one due today first, each with its status and due date

### Requirement: A person without a connected account is asked to connect (REQ-WP-002)

When the viewer has not connected their OpenProject account, or OpenProject refuses their token, the widget SHALL say so
and link to the integration's personal settings. Without the integration it SHALL say the integration is needed. When
OpenProject fails otherwise it SHALL say the work packages could not be loaded.

#### Scenario: Not connected

- **GIVEN** a person who never connected their OpenProject account
- **WHEN** they open a dashboard with "My work packages"
- **THEN** the widget says "Connect your OpenProject account to see your work packages." with a link to connect

### Requirement: A team page lists one project's work packages (REQ-WP-003)

With `scope: 'project'` and a project identifier, the widget SHALL list every open work package of that project, each
with its assignee as the row's detail (the project only when nobody is assigned), as board LpDepartment draws it. The
form SHALL require the project for that scope and allow 1 to 25 work packages.

#### Scenario: Work packages of the team

- **GIVEN** a widget with scope project and project "havenpark" on the department page
- **THEN** the open work packages of Havenpark show for every assignee, each with its assignee and without the project name

### Requirement: The picker offers the widget only with the integration (REQ-WP-004)

The picker SHALL offer "My work packages" only when `integration_openproject` is enabled for the viewer. Outside edit
mode a placed widget SHALL be left out for a viewer without the integration.

#### Scenario: No integration

- **GIVEN** an instance without `integration_openproject`
- **WHEN** a person opens the widget picker
- **THEN** "My work packages" is not offered

### Requirement: A placement notes the number of open work packages (REQ-WP-006)
A `work-packages` placement MAY set `content.noteOpenCount`. When it is `true` and the work packages were read, the
widget MUST report "<n> open" (the number it lists) as the card's header note, preceded by the placement's
`headerNote` and " · " when that is set. Otherwise it MUST NOT report a note.

#### Scenario: The note follows the source name
- GIVEN a placement with `headerNote` "OpenProject" and `noteOpenCount` true
- WHEN four work packages are listed
- THEN the card's header note reads "OpenProject · 4 open"

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/WorkPackagesWidget.spec.js 'reports the number listed as the header note after headerNote with noteOpenCount (REQ-WP-006)' (vitest)

#### Scenario: The count alone without a headerNote
- GIVEN a placement with `noteOpenCount` true and no `headerNote`
- WHEN one work package is listed
- THEN the card's header note reads "1 open"

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/WorkPackagesWidget.spec.js 'reports the count alone without a headerNote' (vitest)

#### Scenario: No option or no read, no note
- GIVEN a placement without `noteOpenCount`, or a read that failed
- WHEN the widget has loaded
- THEN the widget reports no header note

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/WorkPackagesWidget.spec.js 'reports nothing without noteOpenCount, or when the read did not succeed' (vitest)

### Requirement: A placement chooses the row layout and due date wording (REQ-WP-007)
A `work-packages` placement MAY set `content.badgePosition` (`end` or `below`) and `content.dueFormat` (`label` or
`relative`). The widget MUST pass them to its status list. An absent or unknown value MUST keep `end` and `label`.

#### Scenario: Two-line rows with relative due dates
- GIVEN a placement with `badgePosition` "below" and `dueFormat` "relative"
- WHEN the work packages are listed
- THEN each status pill sits under its title and a due date of today reads "today"

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/WorkPackagesWidget.rowLayout.spec.js 'puts each status pill under its title and writes a due date of today as "today"' (vitest, renders nextcloud-vue's real CnStatusList)

#### Scenario: Defaults stay
- GIVEN a placement without these options, or with a value the list does not know
- WHEN the work packages are listed
- THEN each row keeps its pill at the end and its due date as "Due <date>"

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/WorkPackagesWidget.spec.js 'keeps the list defaults without the options or with an unknown value' (vitest)

### Requirement: A placement colours a status by name (REQ-WP-005)
A `work-packages` placement MAY set `content.statusVariants`, a map of status name to badge variant. The widget MUST
draw a status in the variant the map names for it when that is one of the badge's variants (`default`, `primary`,
`success`, `warning`, `error`, `info`, `purple`, `teal`), and in `info` otherwise.

#### Scenario: A mapped status takes its variant
- GIVEN a placement with `statusVariants` `{"New": "default"}`
- WHEN a work package with status "New" is listed
- THEN its status badge is drawn in the `default` variant

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/WorkPackagesWidget.spec.js 'colours a status by name from content.statusVariants, info otherwise' (vitest)

#### Scenario: Any other status keeps info
- GIVEN the same placement
- WHEN a work package with status "In progress" is listed
- THEN its status badge is drawn in the `info` variant

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/WorkPackagesWidget.spec.js 'colours a status by name from content.statusVariants, info otherwise' (vitest)

#### Scenario: An unknown variant or no map changes nothing
- GIVEN a placement whose `statusVariants` is absent, not a map, or names a variant the badge does not know
- WHEN its work packages are listed
- THEN every status badge is drawn in the `info` variant

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/WorkPackagesWidget.spec.js 'keeps every status info when statusVariants is absent or not a map' and 'colours a status by name ...' (vitest)

### Requirement: A placement links the card to the list in OpenProject (REQ-WP-008)
The work packages API MUST answer `listUrl`, the OpenProject page of the list it read, when the integration's instance
address is an http(s) address. A `work-packages` placement MAY set `content.listLink`, a label. When it does and the
list was read with a `listUrl`, the widget MUST report that label and address as the card's link. Without `listLink`,
without a `listUrl`, or after a failed read it MUST report no link.

#### Scenario: The card ends in a link to OpenProject
- GIVEN a placement with `listLink` "Everything in OpenProject" and an integration at https://op.example
- WHEN the person's work packages are listed
- THEN the card ends in the link "Everything in OpenProject" to https://op.example/work_packages

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/WorkPackagesWidget.spec.js 'reports a foot link to the list in OpenProject with listLink, beside the note (REQ-WP-008)', src/components/__tests__/WidgetWrapper.headNote.spec.js 'makes the link a widget reports the card foot link' and WorkPackagesServiceTest::testListsThePersonsOpenWorkPackagesDueDateFirst (listUrl) (vitest, phpunit)

#### Scenario: No link without the option
- GIVEN a placement without `listLink`
- WHEN the work packages are listed
- THEN the card shows no link, as before

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/WorkPackagesWidget.spec.js 'reports no link without listLink, without an OpenProject address, or after a failed read' (vitest)
