# Delta: demo-data-showcases

## MODIFIED Requirements

### Requirement: REQ-DEMO-002 List available showcases endpoint

@e2e exclude Endpoint auth and install-state flags are API contracts: 401/403 and the list shape are pinned by AdminDemoShowcasesControllerTest and Newman's GET /api/admin/demo-showcases. The case-handler gallery entry is covered in the browser under REQ-DEMO-001.

The system MUST expose `GET /api/admin/demo-showcases`, admin-only, returning a JSON array with one item per available showcase: `id`, `name`, `description`, `thumbnailUrl`, `language`, `dashboardCount`, `widgetCount`, `wizardSample` (REQ-DEMO-012), `isInstalled` and, when installed, `installedDashboardUuid`.

#### Scenario: List endpoint requires admin role
- **GIVEN** a non-admin user
- **WHEN** they send `GET /api/admin/demo-showcases`
- **THEN** the system MUST return HTTP 403

#### Scenario: All showcases appear in the list
- **GIVEN** 5 showcase ZIP archives are present
- **WHEN** admin calls `GET /api/admin/demo-showcases`
- **THEN** the response MUST include 5 items
- **AND** each item MUST have `id`, `name`, `description`, `thumbnailUrl`, `language`, `dashboardCount`, `widgetCount`, `wizardSample`, `isInstalled`

#### Scenario: The counts come from the archive
- **GIVEN** a showcase archive holds 2 dashboards with 7 and 5 widget placements
- **WHEN** admin calls `GET /api/admin/demo-showcases`
- **THEN** that item MUST have `dashboardCount: 2` and `widgetCount: 12`
- **AND** the counts MUST be read from the archive itself, not from a stored number

#### Scenario: Installation status is accurate
- **GIVEN** admin has installed showcase `de-bron`
- **WHEN** they call `GET /api/admin/demo-showcases`
- **THEN** the `de-bron` item MUST have `isInstalled: true`
- **AND** MUST include `installedDashboardUuid`

#### Scenario: Installation status is false if not yet installed
- **GIVEN** showcase `horizon-labs` has never been installed
- **WHEN** admin calls `GET /api/admin/demo-showcases`
- **THEN** the `horizon-labs` item MUST have `isInstalled: false`
- **AND** MUST NOT include `installedDashboardUuid` (or it MUST be null)

## ADDED Requirements

### Requirement: REQ-DEMO-012 The wizard samples

The setup wizard's step 3 (REQ-WIZ-005) MUST offer three samples, as board `launchpad/LpInstellen` draws them: Municipal intranet (`zuiddrecht-intranet`), KCC (a new bundled `zuiddrecht-kcc` showcase) and Management (`zuiddrecht-management`). Every other showcase stays in the Demo data tab only.

#### Scenario: The three samples are flagged and ordered
- **GIVEN** the bundled showcases
- **WHEN** admin calls `GET /api/admin/demo-showcases`
- **THEN** the first three items MUST be `zuiddrecht-intranet`, `zuiddrecht-kcc` and `zuiddrecht-management` with `wizardSample: true`
- **AND** every other item MUST have `wizardSample: false`

#### Scenario: The KCC sample is a showcase like the others
- **GIVEN** the bundled showcases
- **WHEN** admin opens the Demo data tab
- **THEN** the `zuiddrecht-kcc` showcase MUST be listed with its name and description in en and nl
- **AND** it MUST install and uninstall there like every other showcase (REQ-DEMO-001)

#### Scenario: The KCC sample installs
- **GIVEN** the `zuiddrecht-kcc` showcase is not installed
- **WHEN** admin calls `POST /api/admin/demo-showcases/zuiddrecht-kcc/install`
- **THEN** its dashboards MUST be created with the queue, the live waiting time and the knowledge base link widgets the card describes
