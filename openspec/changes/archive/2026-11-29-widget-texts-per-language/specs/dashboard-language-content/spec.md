# dashboard-language-content

## MODIFIED Requirements

### Requirement: REQ-DASH-038 Translation Schema

The system MUST store per-language name and description for a dashboard in the dedicated
`oc_launchpad_dash_translations` table, exactly one row per (dashboard, language) pair, and exactly one row per
dashboard marked primary. A variant MUST NOT hold a widget tree: the widgets and their per-language texts live in the
one widget tree (widget-texts-per-language REQ-WTL-001). The `widget_tree_json` column stays one release for the fold
(REQ-WTL-004) and is dropped the release after (REQ-WTL-005).

#### Scenario: Translation table structure

- GIVEN the schema migration is applied
- THEN the `oc_launchpad_dash_translations` table MUST exist with columns: `id` (auto-increment primary key), `dashboardUuid VARCHAR(36)`, `languageCode VARCHAR(16)`, `name VARCHAR(255)`, `description LONGTEXT`, `isPrimary SMALLINT(0/1)`, `createdAt DATETIME`, `updatedAt DATETIME`
- AND a composite unique constraint MUST exist on `(dashboardUuid, languageCode)` to prevent duplicate language variants per dashboard
@e2e exclude the schema shape (columns, types, indexes) is not observable over HTTP; the unique pair's effect is asserted by duplicate-language-returns-conflict-error

#### Scenario: Primary variant enforcement

- GIVEN any dashboard record
- THEN exactly ONE row MUST have `isPrimary = 1` for that dashboard's UUID
- AND the service layer MUST guarantee this invariant

#### Scenario: Backwards-compatible backfill

- GIVEN a dashboard that predates the translation table, with no translation rows
- WHEN it is first read or saved
- THEN the service MUST seed one primary row with the dashboard's `name`, `description` and the owner's Nextcloud language ('en' when unset), and no widget tree
- AND the live placements MUST stay the one widget tree, untouched
@e2e exclude every create path seeds the row; the lazy seed is pinned in tests/Unit/Service/DashboardTranslationServiceTest.php

#### Scenario: Variant isolation from dashboard record

- GIVEN a dashboard and its translation records
- THEN updates to the dashboard's `name` or `description` in `oc_launchpad_dashboards` MUST NOT affect the translation records
- AND the workspace page MUST read the name and description from the translation table when the dashboard has more than one variant

### Requirement: REQ-DASH-040 Create Translation Variant

Users MUST be able to create new language variants for a dashboard. A new variant holds a name and a description;
it never holds a widget tree. `copyFrom` MAY name an existing variant or `primary` and copies name and description
only; without `copyFrom` the variant starts empty, and readers in that language see the primary language until the
texts are filled (REQ-WTL-006).

#### Scenario: Create a new translation variant

- GIVEN user "alice" owns a dashboard with a primary 'en' variant
- WHEN she sends `POST /api/dashboards/{uuid}/translations` with body `{"languageCode": "nl", "name": "Mijn Dashboard", "description": "Beschrijving"}`
- THEN the system MUST create a new translation row with `languageCode='nl'`, `name='Mijn Dashboard'`, `description='Beschrijving'` and `isPrimary=0`
- AND the response MUST return HTTP 201 with the created translation object, without `widgetTreeJson`

#### Scenario: Create variant without copyFrom (defaults to primary)

- GIVEN user "alice" owns a dashboard with primary 'en' variant
- WHEN she sends `POST /api/dashboards/{uuid}/translations` with body `{"languageCode": "de"}`
- THEN the system MUST create a variant with empty `name` and `description` and `isPrimary=0`
- AND the Languages tab MUST show the primary values as placeholders

#### Scenario: Create variant by copying from non-primary variant

- GIVEN a dashboard has 'en' (primary) and 'nl' (secondary) variants
- WHEN user "alice" sends `POST /api/dashboards/{uuid}/translations` with body `{"languageCode": "de", "copyFrom": "nl"}`
- THEN the system MUST copy the 'nl' variant's name and description, nothing else
- AND the response MUST return HTTP 201

#### Scenario: A tree in the body is refused

- WHEN user "alice" sends `POST /api/dashboards/{uuid}/translations` with `widgetTreeJson` in the body
- THEN the system MUST return HTTP 410 and create nothing

#### Scenario: Duplicate language returns conflict error

- GIVEN a dashboard has an 'en' variant
- WHEN user "alice" sends `POST /api/dashboards/{uuid}/translations` with body `{"languageCode": "en"}`
- THEN the system MUST return HTTP 409
- AND the response body MUST include an error message (localized to 'nl' or 'en' based on user locale)

#### Scenario: Cross-user access is rejected

- GIVEN user "alice" owns a dashboard
- WHEN user "bob" sends `POST /api/dashboards/{uuid}/translations`
- THEN the system MUST return HTTP 403
- AND no variant MUST be created

### Requirement: REQ-DASH-041 Update Translation Variant

Users MUST be able to update a translation variant's name and description. Widget texts are not updated here:
they are edited per language in the widget window and stored in the one tree (REQ-WTL-001); a body with
`widgetTreeJson` MUST be refused with HTTP 410.

#### Scenario: Update translation name and description

- GIVEN user "alice" owns a dashboard with an 'nl' variant
- WHEN she sends `PUT /api/dashboards/{uuid}/translations/nl` with body `{"name": "Updated Name", "description": "Updated desc"}`
- THEN the system MUST update the 'nl' variant's `name` and `description` fields
- AND set `updatedAt` to the current timestamp
- AND return HTTP 200 with the updated translation object

#### Scenario: Update translation widget tree

- GIVEN user "alice" owns a dashboard with an 'en' variant
- WHEN she sends `PUT /api/dashboards/{uuid}/translations/en` with body `{"widgetTreeJson": "{...}"}`
- THEN the system MUST return HTTP 410 with a message that widget texts are edited in the widget window
- AND change nothing

#### Scenario: Cross-user update is rejected

- GIVEN user "alice" owns a dashboard
- WHEN user "bob" sends `PUT /api/dashboards/{uuid}/translations/en`
- THEN the system MUST return HTTP 403

#### Scenario: Update non-existent variant returns 404

- GIVEN a dashboard has only 'en' and 'nl' variants
- WHEN user "alice" sends `PUT /api/dashboards/{uuid}/translations/de`
- THEN the system MUST return HTTP 404

#### Scenario: Partial updates are supported

- GIVEN a dashboard's 'nl' variant has name='Original Name', description='Original desc'
- WHEN user "alice" sends `PUT /api/dashboards/{uuid}/translations/nl` with body `{"name": "New Name"}`
- THEN the system MUST update only the `name` field
- AND `description` MUST remain unchanged

### Requirement: A dashboard owner manages language versions in the settings dialog (REQ-LANGUI-001)

The dashboard settings dialog MUST have a "Languages" tab, hidden while creating, as board
`launchpad/LpDashboardInstellingen` (panel "Ook: het tabblad Talen") draws it: each language with its name and
description, the primary marked, and how complete the language is (REQ-WTL-006). It MUST let the owner add a
language (which starts empty), edit a language's name and description, remove a non-primary language (which also
removes that language's widget texts, after confirmation) and make another language primary. It MUST say that widget
texts are translated in the widget window, and MUST NOT offer "copy from" or edit widget texts.

#### Scenario: Add a Dutch version

- **GIVEN** Sanne owns "Intranet" whose only language is English
- **WHEN** she opens Settings, Languages, chooses "Add language" and picks Dutch
- **THEN** Dutch is listed, empty, reading "0 of m widget texts, m fall back to English", and she can type its name

#### Scenario: Primary switch

- **GIVEN** "Intranet" has English (primary) and Dutch
- **WHEN** she makes Dutch primary
- **THEN** Dutch is marked primary, English is a normal language, and no widget text changes language (REQ-WTL-002)
