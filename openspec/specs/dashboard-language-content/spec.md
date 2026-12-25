---
status: implemented
---

# Dashboard Language Content Specification

## Purpose

Per-language content variants for LaunchPad dashboards. A single dashboard can carry multiple localised widget trees, names, and descriptions. The viewer's Nextcloud locale (or an explicit `?lang=` query parameter) is matched against the available variants; when no match is found the system falls back to the dashboard's primary variant. Each dashboard MUST have exactly one row marked `isPrimary = 1`. New dashboards auto-seed a primary translation in the owner's current Nextcloud locale.

## Data Model

Per-language variants are stored in a dedicated `oc_launchpad_dash_translations` table that is independent from the parent `oc_launchpad_dashboards` row. This keeps existing dashboards working unchanged and isolates the translation lifecycle from the dashboard lifecycle.

Columns:
- **id**: BIGINT auto-increment primary key
- **dashboardUuid**: VARCHAR(36) — references `oc_launchpad_dashboards.uuid`
- **languageCode**: VARCHAR(16) — normalised ISO 639-1 base code (`nl`, `en`, `de`, `fr`); see normalisation rule below
- **name**: VARCHAR(255) — localised dashboard name
- **description**: TEXT — localised description
- **widgetTreeJson**: TEXT — localised widget tree
- **isPrimary**: SMALLINT (0/1) — exactly one row per dashboard MUST be primary (service-enforced)
- **createdAt** / **updatedAt**: DATETIME

Indexes:
- `launchpad_trans_dash_idx` on `(dashboard_uuid)` — variant lookups by dashboard
- `launchpad_trans_unique_idx` UNIQUE on `(dashboard_uuid, language_code)` — enforces one row per (dashboard, language) pair
- `launchpad_trans_primary_idx` on `(dashboard_uuid, is_primary)` — accelerates primary-variant lookup

## Locale Resolution Strategy

`DashboardTranslationMapper::normaliseLanguageCode()` collapses any input locale (`nl_NL`, `nl-BE`, `EN`, `de_DE`) to the lowercased 2-character base code (`nl`, `en`, `de`). All stored codes and lookups go through this normaliser, so the spec's "exact" and "language-part" matches collapse into a single deterministic lookup. When no matching row exists, the resolver falls back to the dashboard's primary variant. When a dashboard has no translation rows at all, the read endpoints materialise an in-memory variant from the dashboard's own `name` / `description` fields so legacy dashboards remain readable (REQ-DASH-044).

## Requirements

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

### Requirement: REQ-DASH-039 Locale Resolution and Primary Fallback

The system MUST resolve the appropriate translation variant for a requesting user using a three-tier matching strategy: exact language match first, then language-part match, then primary variant fallback.

#### Scenario: Exact language match

- GIVEN a dashboard has variants for 'en', 'nl' and 'de' (created as 'de-DE', stored under its base code 'de')
- AND the user's Nextcloud locale is set to 'de-DE'
- WHEN `GET /api/dashboards/{uuid}` is called (no ?lang param)
- THEN the system MUST return the 'de' variant
- AND the response MUST include `currentLanguage: 'de'`, `isFallback: false`

#### Scenario: Language-part match (prefix fallback)

- GIVEN a dashboard has variants for 'en' and 'nl' (no 'nl-BE')
- AND the user's Nextcloud locale is 'nl-BE'
- WHEN `GET /api/dashboards/{uuid}` is called (no ?lang param)
- THEN the system MUST match the 'nl' variant by language prefix
- AND the response MUST include `currentLanguage: 'nl'`, `isFallback: false`

#### Scenario: Primary fallback when no locale match

- GIVEN a dashboard has primary variant in 'en', and secondary variants in 'nl', 'de'
- AND the user's Nextcloud locale is 'fr' (no French variant exists)
- WHEN `GET /api/dashboards/{uuid}` is called (no ?lang param)
- THEN the system MUST return the primary ('en') variant
- AND the response MUST include `currentLanguage: 'en'`, `isFallback: true`

#### Scenario: Explicit language override via query parameter

- GIVEN a dashboard has variants for 'en', 'nl', 'de'
- AND the user's Nextcloud locale is 'en'
- WHEN `GET /api/dashboards/{uuid}?lang=de` is called
- THEN the system MUST return the 'de' variant, ignoring the user's locale
- AND the response MUST include `currentLanguage: 'de'`, `isFallback: false`

#### Scenario: Explicit lang parameter with no matching variant returns 404

- GIVEN a dashboard has only 'en' and 'nl' variants
- WHEN `GET /api/dashboards/{uuid}?lang=ja` is called
- THEN the system MUST return HTTP 404
- AND MUST NOT fall back to the primary variant (explicit lang param is strict)

#### Scenario: Available languages list

- GIVEN a dashboard has variants for 'en', 'nl', 'de-DE', 'fr'
- WHEN `GET /api/dashboards/{uuid}` is called
- THEN the response MUST include `availableLanguages: ['de', 'en', 'fr', 'nl']` (sorted alphabetically; a variant is stored under its base language code, so 'de-DE' is listed as 'de')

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

@e2e exclude covered by DashboardTranslationApiControllerGuardsTest::testAWidgetTreeIsRetired (phpunit)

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

### Requirement: REQ-DASH-042 Delete Translation Variant

Users MUST be able to delete language variants, with a guard against deleting the only remaining variant.

#### Scenario: Delete a non-primary variant

- GIVEN user "alice" owns a dashboard with 'en' (primary) and 'nl' (secondary) variants
- WHEN she sends `DELETE /api/dashboards/{uuid}/translations/nl`
- THEN the system MUST delete the 'nl' variant row
- AND the response MUST return HTTP 200

#### Scenario: Delete when multiple variants remain

- GIVEN a dashboard has 'en' (primary), 'nl', and 'de' variants
- WHEN user "alice" sends `DELETE /api/dashboards/{uuid}/translations/nl`
- THEN the system MUST allow the deletion (other variants remain)
- AND the dashboard's primary variant MUST still be accessible

#### Scenario: Cannot delete the only remaining variant

- GIVEN user "alice" owns a dashboard with only one variant ('en', primary)
- WHEN she sends `DELETE /api/dashboards/{uuid}/translations/en`
- THEN the system MUST return HTTP 400
- AND the response MUST include an error message: "Cannot delete the only language variant. Promote another variant to primary first."
- AND the variant MUST NOT be deleted

#### Scenario: Delete primary variant when others exist

- GIVEN a dashboard has 'en' (primary), 'nl', and 'de' variants
- WHEN user "alice" sends `DELETE /api/dashboards/{uuid}/translations/en`
- THEN the system MUST return HTTP 400 (primary cannot be directly deleted)
- AND the error message MUST indicate: "Cannot delete the primary variant. Use POST /api/dashboards/{uuid}/translations/{lang}/set-primary to promote another variant first."
- AND the variant MUST NOT be deleted

#### Scenario: Cross-user delete is rejected

- GIVEN user "alice" owns a dashboard
- WHEN user "bob" sends `DELETE /api/dashboards/{uuid}/translations/nl`
- THEN the system MUST return HTTP 403

### Requirement: REQ-DASH-043 Promote Variant to Primary

Users MUST be able to promote a non-primary variant to become the new primary, downgrading the current primary.

#### Scenario: Promote a secondary variant

- GIVEN user "alice" owns a dashboard with 'en' (primary, isPrimary=1) and 'nl' (secondary, isPrimary=0)
- WHEN she sends `POST /api/dashboards/{uuid}/translations/nl/set-primary`
- THEN the system MUST set 'nl' variant's `isPrimary=1`
- AND set 'en' variant's `isPrimary=0`
- AND return HTTP 200 with the promoted translation object

#### Scenario: Promote idempotent when already primary

- GIVEN a dashboard's 'en' variant is already primary (isPrimary=1)
- WHEN user "alice" sends `POST /api/dashboards/{uuid}/translations/en/set-primary`
- THEN the system MUST return HTTP 200 (idempotent operation)
- AND the variant MUST remain primary
- AND no other variant MUST be affected

#### Scenario: Only one variant can be primary

- GIVEN a dashboard has 'en' (primary), 'nl', and 'de' variants
- WHEN user "alice" sends `POST /api/dashboards/{uuid}/translations/de/set-primary`
- THEN the system MUST set 'de' `isPrimary=1`
- AND set 'en' `isPrimary=0`
- AND ensure 'nl' remains `isPrimary=0`
- AND return HTTP 200

#### Scenario: Cross-user promotion is rejected

- GIVEN user "alice" owns a dashboard
- WHEN user "bob" sends `POST /api/dashboards/{uuid}/translations/nl/set-primary`
- THEN the system MUST return HTTP 403

#### Scenario: Promote non-existent variant returns 404

- GIVEN a dashboard has only 'en' variant
- WHEN user "alice" sends `POST /api/dashboards/{uuid}/translations/ja/set-primary`
- THEN the system MUST return HTTP 404

### Requirement: REQ-DASH-044 Backwards Compatibility and Dashboard Deletion

Existing dashboards without translation rows MUST continue to function as before. Deleting a dashboard MUST cascade-delete all its translation variants.

#### Scenario: Pre-migration dashboard behaves as single-variant

- GIVEN a dashboard was created before the translation schema was deployed
- AND no migration has run yet (no translation rows exist)
- WHEN `GET /api/dashboards/{uuid}` is called
- THEN the system MUST treat the dashboard's existing `widgetTreeJson`, `name`, `description` as the primary variant
- AND the response MUST include `availableLanguages: ['en']` (or the owner's locale if available)
- AND MUST be indistinguishable from a post-migration dashboard with one primary variant
@e2e exclude needs a dashboard with no translation rows, and every create path seeds one (DashboardService::completeNewDashboard); the in-memory materialisation is pinned in tests/Unit/Controller/DashboardTranslationApiControllerResolvedTest.php and tests/Unit/Service/DashboardTranslationServiceTest.php (testMaterialiseLegacyVariantUsesDashboardFields)

#### Scenario: Post-migration, dashboard has backfilled primary translation

- GIVEN the migration has run on a pre-existing dashboard
- WHEN a query is issued for the dashboard's translations
- THEN exactly one translation row MUST exist with `isPrimary=1`
- AND the row's `languageCode` MUST match the dashboard owner's Nextcloud locale at migration time (or 'en' fallback)
@e2e exclude needs a dashboard that predates the migration, and the migration has no backfill step (see Backwards-compatible backfill); the seed in the owner's language is pinned in tests/Unit/Service/DashboardTranslationServiceTest.php (testSeedPrimaryUsesOwnerLocale, testSeedPrimaryIdempotent)

#### Scenario: Dashboard deletion cascades to translations

- GIVEN user "alice" owns a dashboard with 3 translation variants
- WHEN she sends `DELETE /api/dashboard/{id}` (dashboard deletion endpoint)
- THEN the system MUST delete the dashboard record
- AND all 3 translation rows MUST be cascade-deleted via `DashboardTranslationMapper::deleteByDashboardUuid()`
- AND subsequent queries for the dashboard's translations MUST return empty results
@e2e exclude a deleted dashboard's translation rows cannot be observed: every translation route answers 404 once the parent is gone. Only the delegation is pinned (tests/Unit/Service/DashboardTranslationServiceTest.php testDeleteAllForDashboardForwardsToMapper); no test pins that DashboardService::deleteChildRows calls it

#### Scenario: Admin template dashboard with translations

- GIVEN an admin template dashboard has 'en' and 'de' variants
- WHEN a user copies the template via the existing template distribution flow
- THEN the system MUST create a personal dashboard copy with its own primary variant in the user's locale
- AND the copied variant's widget tree, name, description MUST be seeded from the template's primary variant
- AND the copied dashboard MUST be independent from the template (translation updates to the template do NOT affect the copy)
@e2e exclude cannot be seeded: admin templates are stored with userId null (lib/Service/AdminTemplateService.php:263) and every translation write requires the caller to own the dashboard (DashboardTranslationApiController::assertOwner), so no request can give a template variants; TemplateService::createDashboardFromTemplate also seeds no translation for the copy. No test pins it

#### Scenario: Migration rollback removes translation table

- GIVEN the migration has been applied and translation data exists
- WHEN the migration is rolled back via `postSchemaChange()` in reverse
- THEN the `oc_launchpad_dash_translations` table MUST be dropped
- AND existing dashboard records MUST remain unaffected (the widget tree is still in `oc_launchpad_dashboards`)
@e2e exclude never built: lib/Migration/Version001017Date20260502130000.php has only changeSchema() and no rollback step (git log -S postSchemaChange on it finds nothing), and Nextcloud never runs migrations in reverse; no test exists

### Requirement: REQ-DASH-045 The dashboard list names each dashboard in the reader's language

`GET /api/dashboards/visible`, and the same list in the workspace page's initial state, MUST give each dashboard the
name of its translation in the reader's Nextcloud language (REQ-DASH-039), and the dashboard's own name, the primary
language, when it has no translation in that language or that translation's name is empty (REQ-WTL-003,
REQ-LANGUI-002). The list MUST read the names of every listed dashboard in one query, not one per dashboard.

#### Scenario: A Dutch reader of an English dashboard
@e2e exclude a server payload shape; pinned by tests/Unit/Controller/DashboardPayloadsTest.php::testVisibleListNamesDashboardsInTheReadersLanguage

- **GIVEN** a dashboard named "Today" with an `en` translation (primary) and an `nl` translation named "Vandaag"
- **AND** a dashboard named "Team" with only an `en` translation
- **WHEN** a user whose Nextcloud language is Dutch reads `GET /api/dashboards/visible`
- **THEN** the first dashboard MUST be named "Vandaag" and the second "Team"
- **AND** a user whose language is English or German MUST get "Today" and "Team"

#### Scenario: The organisation's start page in the reader's language

- **GIVEN** the start page the app creates (slug `start`, the `default` group) named "Today" with its English description and no translations
- **WHEN** a user whose Nextcloud language is Dutch reads the dashboard list, or opens the start page without the right to change it
- **THEN** the start page MUST be named "Vandaag" and carry its Dutch description
- **AND** someone who may change it MUST get the stored "Today", so a save does not write the translation over it
- **AND** once an administrator renames it, every reader MUST get the administrator's name

@e2e exclude covered by DashboardPayloadsTest::testVisibleListNamesTheStartPageInTheReadersLanguage and DashboardPayloadsTest::testAReaderOfTheStartPageGetsItsTextsInTheirLanguage (phpunit)

#### Scenario: The start page's seeded widget texts in the reader's language

- **GIVEN** the start page as the app seeds it (REQ-DWB-008) on an English instance, with "First thing today", the
  heading "At work today" over "Calendar and where you left off", "News and colleagues" and "Find a colleague"
- **WHEN** a user whose Nextcloud language is Dutch opens it without the right to change it, in the workspace, on its
  address or in the first paint
- **THEN** each of those widget titles and heading descriptions MUST show in Dutch ("Vandaag eerst", "Vandaag aan het
  werk", "Agenda en waar je gebleven was", "Nieuws en collega's", "Vind een collega"), as the page's name does
- **AND** a start page seeded on a Dutch instance MUST read in English for an English reader
- **AND** someone who may change it MUST get the stored texts, so a save does not write the translation over them
- **AND** a title or description an administrator changed MUST show as written for every reader

@e2e exclude covered by DashboardPayloadsTest::testAReaderOfTheStartPageGetsItsSeededWidgetTextsInTheirLanguage and DashboardPayloadsTest::testAStartPageSeededInTheInstanceLanguageReadsInEnglish (phpunit)

### Requirement: A dashboard owner manages language versions in the settings dialog (REQ-LANGUI-001)

The dashboard settings dialog MUST have a "Languages" tab, hidden while creating, as board
`launchpad/LpDashboardSettings` (panel "Ook: het tabblad Talen") draws it: each language with its name and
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

### Requirement: The workspace page shows the reader's language (REQ-LANGUI-002)

When a dashboard has more than one variant, the workspace page MUST show the variant that matches the reader's
Nextcloud language, and the primary with a visible note when none matches. For a reader who may not change the
dashboard, the variants come from the published version's snapshot (dashboards REQ-PUB-003), so a draft rename or a
draft widget tree in one language is not shown until the dashboard is published; there is no per-language
publication, one draft and one published version cover every language.

#### Scenario: Reader in Dutch

- **GIVEN** "Intranet" has Dutch and English variants and Jan's Nextcloud language is Dutch
- **WHEN** Jan opens "Intranet"
- **THEN** he sees the Dutch name and description

#### Scenario: Reader in German

- **GIVEN** the same dashboard and Petra's language is German
- **WHEN** Petra opens it
- **THEN** she sees the primary variant and a note "Shown in the primary language"

#### Scenario: A draft rename stays with the editors

- **GIVEN** "Intranet" is published and Femke renames the Dutch variant in the Languages tab and saves
- **WHEN** Jan opens it before she publishes
- **THEN** he sees the published Dutch name, and the new name after she publishes

@e2e exclude a reader page in another language needs a second dashboard language set up through the language tabs; pinned by tests/Unit/Service/PlacementReaderTest.php::testAReaderGetsThePublishedLanguages


## Non-Functional Requirements

- **Performance**: Locale resolution (normalisation + database lookup) MUST complete in <100ms per request. `GET /api/dashboards/{uuid}/resolved` MUST return within 500ms including all translation metadata.
- **Data integrity**: The invariant "exactly one primary variant per dashboard UUID" MUST be maintained even under concurrent requests. Delete guards MUST prevent orphaning dashboards with zero variants.
- **Localization**: All new error messages MUST be translatable to Dutch and English per the i18n requirement.
- **Backwards compatibility**: Dashboards created before the translation feature MUST continue to work without manual intervention; the legacy materialiser keeps reads working until the seed retries via a subsequent translation API call.

## Implementation Notes

- REQ-DASH-038 (Translation schema): `lib/Migration/Version001017Date20260502130000.php` + `lib/Migration/DashboardTranslationTableBuilder.php` add the `launchpad_dash_translations` table with the unique `(dashboard_uuid, language_code)` index. Entity at `lib/Db/DashboardTranslation.php`; mapper at `lib/Db/DashboardTranslationMapper.php`.
- REQ-DASH-039 (Locale resolution): `DashboardTranslationMapper::normaliseLanguageCode()` collapses any locale string to its 2-character base code; `DashboardTranslationService::resolveForLocale()` returns `{translation, isFallback}` or `null`. Strict `?lang=` semantics live in `DashboardTranslationApiController::resolved()`.
- REQ-DASH-040..043 (CRUD + promote): `DashboardTranslationService::createVariant()`, `updateVariant()`, `deleteVariant()`, `promoteVariantToPrimary()` — last/primary delete guards raise distinguishable sentinel exceptions mapped to HTTP 400 by the controller.
- REQ-DASH-044 (Backwards compatibility + cascade): `DashboardService::createDashboard()` calls `DashboardTranslationService::seedPrimaryFor()` after insert; `DashboardService::deleteDashboard()` cascades via `DashboardTranslationService::deleteAllForDashboard()` for both single-row and subtree delete paths. Legacy dashboards without translation rows are materialised in-memory by `DashboardTranslationService::materialiseLegacyVariant()`.

### Standards & References

- Nextcloud Controller patterns: `OCP\AppFramework\Controller`, `#[NoAdminRequired]` attribute
- Locale storage convention: ISO 639-1 base code (`nl`, `en`, `de`, `fr`); higher-resolution BCP-47 codes are normalised before storage / lookup (design D2)
- WCAG 2.1 AA: language switcher UI elements should be keyboard-operable
