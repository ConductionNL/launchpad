## MODIFIED Requirements

### Requirement: REQ-DWMS-003 Reports the product ships

The system MUST ship its reports as templates of OpenRegister's report engine,
each in the app that owns the register the report reads: an id, a title, a
description, the sections to compute and their rendering. Launchpad MUST NOT
compute report figures itself. The templates MUST be listed in a gallery, MUST
be runnable without composing a dashboard, and MUST NOT be editable in place. A report whose registers or
schemas are absent MUST NOT error when opened: OpenRegister's report engine
answers with its own message naming what is missing. A result is saved as an
ordinary dashboard by adding a report widget over the template to a dashboard of
the user's own; launchpad has no save action of its own.

Candidate C-reporting-2, `could`, one driven passer (glpi).

#### Scenario: Each definition has an owner

- **GIVEN** the definitions launchpad shipped in `lib/Settings/reports.json`
- **WHEN** the reports move to the report engine
- **THEN** each one exists as a template in the app that owns the register it reads, or is dropped with a reason in this change

#### Scenario: Same figures

- **GIVEN** a fixture and launchpad's output per definition before the move
- **WHEN** the new templates render on the same fixture
- **THEN** the figures are equal

#### Scenario: A report runs on a fresh instance

- **GIVEN** a new instance with no dashboards
- **WHEN** an administrator opens the report gallery and runs "Open cases by handler"
- **THEN** the report renders without anything being composed first

#### Scenario: A report whose schema is missing says so

- **GIVEN** a report declaring a schema the instance has not installed
- **WHEN** the report is opened
- **THEN** the report engine names the missing schema and no error page is shown

#### Scenario: Widgets read templates

- **GIVEN** a launchpad dashboard with report widgets
- **WHEN** it loads
- **THEN** each widget reads an engine template through `endpointSource`

@e2e exclude the templates and the widget data source are OpenRegister's; launchpad's own part is the template file, checked by tests/Unit/Settings/ReportDefinitionTemplatesTest.php (phpunit)

#### Scenario: The engine is gone

- **GIVEN** launchpad main after this change
- **WHEN** the tree is searched
- **THEN** `ReportApiController`, `lib/Service/Reporting/ReportLibrary.php`, `ReportDefinitions.php`, `AreaAggregation.php` and `lib/Settings/reports.json` no longer exist and `/api/reports*` is removed; the gallery reads the `report-templates` register

@e2e exclude a removed route has no behaviour to drive; the removal is covered by the routes file and the manifest check (npm run check:manifest)
