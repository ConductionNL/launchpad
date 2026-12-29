---
status: done
---

# Dashboard Export & Import Specification

## Purpose

Dashboard export and import allow LaunchPad administrators to create versioned snapshots of dashboard configurations, widgets, metadata fields, and associated assets. Snapshots are portable across Nextcloud instances, enabling backup, disaster recovery, template authoring, and cross-instance sharing. This capability defines a standardised ZIP container format (`launchpad-export-v1.zip`), collision handling semantics, and API/CLI endpoints for end-to-end export-import workflows. Downstream capabilities such as `confluence-html-import` consume the same ZIP shape, so the manifest schema (`schemaVersion: 1`) is treated as a stable contract.

## Data Model


### ZIP Container Format: `launchpad-export-v1.zip`

```
launchpad-export-v1.zip
├── manifest.json
├── dashboards/
│   ├── <uuid-1>.json
│   └── <uuid-2>.json
├── assets/
│   ├── icons/
│   └── widgets/<placement-uuid>/
└── metadata-fields.json
```

### manifest.json

```json
{
  "schemaVersion": 1,
  "exportedAt": "2026-05-01T14:32:00Z",
  "exportedBy": "admin",
  "launchpadVersion": "launchpad/v1",
  "scope": "site",
  "dashboardCount": 42,
  "includedAssets": ["icons", "widgetUploads", "metadataFields"]
}
```

Fields: `schemaVersion` (integer, currently `1`), `exportedAt` (ISO 8601 UTC), `exportedBy` (Nextcloud user ID), `launchpadVersion` (informational), `scope` (`"dashboard"` or `"site"`), `dashboardCount` (integer), `includedAssets` (array of strings).

### dashboards/<uuid>.json

Each dashboard is a JSON object with complete state — UUID, owner, name, description, type, basedOnTemplate, gridColumns, permissionLevel, targetGroups, isDefault, isActive, createdAt, updatedAt, parentUuid, slug, sortOrder, publicationStatus, widget placements (full grid config, style config, custom title/icon, sort order), and metadata field assignments.

### metadata-fields.json

Array of field definitions (`id`, `key`, `name`, `type`, `required`, `default`, `pattern`, `createdAt`) referenced by exported dashboards.

## Requirements
### Requirement: REQ-EXIM-001 ZIP Format Definition

The export output MUST be a ZIP container with a versioned schema that includes manifest, dashboards, assets, and metadata field definitions. The container MUST be self-describing and machine-parseable.

#### Scenario: Single-dashboard export contains all required files
- GIVEN an admin exports a single dashboard via `POST /api/admin/export?scope=dashboard&dashboardUuid=<uuid>`
- WHEN the export completes
- THEN the response MUST be a ZIP archive with:
  - `manifest.json` at the root
  - `dashboards/<uuid>.json` containing the exported dashboard state
  - `metadata-fields.json` containing any metadata fields referenced by the dashboard
  - `assets/icons/` directory (if dashboard has an icon)
  - `assets/widgets/` directory (if dashboard widgets have uploaded files)
- AND the manifest MUST declare `scope: "dashboard"` and `dashboardCount: 1`
- AND all file paths inside the ZIP MUST be relative (no leading `/`)

@e2e exclude The admin page exports the whole site; there is no control for exporting one dashboard, so only a direct API caller reaches this. The archive layout is pinned by ExportServiceTest::testExportDashboardProducesValidArchive. Its metadata-fields and assets clauses are REQ-EXIM-006 and REQ-EXIM-007, each with its own tests.

#### Scenario: Site export includes all dashboards
- GIVEN an admin exports the entire site via `POST /api/admin/export?scope=site`
- WHEN the export completes
- THEN the ZIP MUST contain one JSON file per dashboard in `dashboards/` (personal, admin_template, group_shared)
- AND the manifest MUST declare `scope: "site"` and `dashboardCount: N` matching the actual count
- AND a single `metadata-fields.json` MUST be present (what it should contain is REQ-EXIM-006, which is not implemented: the file is always an empty list)

@e2e exclude covered by tests/Unit/Service/ExportServiceTest.php::testExportSiteCollectsAllDashboards and ::testExportSiteCollectsGroupDashboardsOnce (phpunit: an admin template, personal dashboards with their descendants and group dashboards each get a `dashboards/<uuid>.json`, none twice, the manifest says `scope: site` with a `dashboardCount` equal to the file count, and `metadata-fields.json` is present). That the file is an empty list is the unbuilt REQ-EXIM-006.

#### Scenario: Manifest schema version enforces forward compatibility
- GIVEN the export ZIP is created with `manifest.json`
- WHEN the manifest is written
- THEN `schemaVersion` MUST be set to `1`
- AND the importer MUST reject any ZIP with unsupported schemaVersion (e.g., 2, 0) with HTTP 400

@e2e exclude covered by tests/Unit/Service/ExportServiceTest.php::testManifestStructure (phpunit: the manifest carries schemaVersion 1) and tests/Unit/Service/ImportServiceManifestValidationTest.php::testAVersionBelowOneOrNotAnIntegerIsRefusedWithoutUpgradeAdvice and ::testAnUnsupportedSchemaVersionImportsNoDashboard (phpunit: versions 0, "2" and 2 are refused); the HTTP 400 status itself is not asserted

#### Scenario: Asset paths are normalized in dashboard JSON
- GIVEN a dashboard contains an icon and a widget with an uploaded image
- WHEN the dashboard is serialized to `dashboards/<uuid>.json`
- THEN all file references MUST use relative asset paths (e.g., `"assets/icons/dashboard-icon.png"` or `"assets/widgets/<placement-uuid>/image.png"`)
- AND these paths MUST correspond to actual files in the ZIP archive

@e2e exclude Asserted at the archive level by tests/Unit/Service/DashboardAssetExportTest.php::testBundlesTheIconAndWidgetFiles: a launchpad resource the icon or a widget config references is written to `assets/icons/<name>` or `assets/widgets/<dashboard uuid>/<name>`, and the payload names that path. Widget files are grouped per dashboard, not per placement. tests/Unit/Service/DashboardAssetRoundTripTest.php carries an icon through export and import.

### Requirement: REQ-EXIM-002 Dashboard Scope Export

@e2e exclude Single-dashboard export has no control on the admin page, which offers "Download all dashboards" only, so none of these is reachable from a browser. They are pinned by AdminControllerExportImportTest: testExportDashboardNotFoundReturns404, testExportDashboardRejectsInvalidUuidFormat and testExportDashboardRequiresUuid (each asserting the message, not just the status), and by ExportServiceTest::testSerializeDashboardEmbedsWidgets and testExportDashboardProducesValidArchive. The metadata-fields clause is REQ-EXIM-006 and not implemented.

An admin MUST be able to export a single dashboard with all its configuration, widgets, and associated assets. The export MUST include only the selected dashboard and its dependencies (metadata fields and assets).

#### Scenario: Export single dashboard with widgets
- GIVEN a dashboard with 3 widgets and 2 metadata field assignments
- WHEN admin calls `POST /api/admin/export?scope=dashboard&dashboardUuid=<uuid>`
- THEN the response MUST be HTTP 200 with Content-Type `application/zip`
- AND the ZIP MUST contain exactly one dashboard JSON file
- AND the dashboards JSON MUST include all 3 widgets with their full config (row, column, width, height, config object)
- AND the metadata-fields.json MUST include only the 2 fields referenced by the dashboard (not unrelated instance metadata)

@e2e exclude partly covered by tests/Unit/Service/ExportServiceTest.php::testSerializeDashboardEmbedsWidgets and ::testExportDashboardProducesValidArchive (phpunit: the archive holds one dashboard file, its widgets are embedded without database ids, and the manifest counts 1). Not asserted: the HTTP 200 and `application/zip` header, all of a widget's grid fields with 3 widgets, and the two metadata fields, which are not built (REQ-EXIM-006).

#### Scenario: Export non-existent dashboard
- GIVEN an admin calls `POST /api/admin/export?scope=dashboard&dashboardUuid=00000000-0000-0000-0000-000000000000`
- AND that UUID does not exist in the instance
- THEN the system MUST return HTTP 404

@e2e exclude covered by tests/Unit/Controller/AdminControllerExportImportTest.php::testExportDashboardNotFoundReturns404 (phpunit: a UUID the service does not find answers 404)

#### Scenario: Invalid UUID format rejected
- GIVEN an admin calls `POST /api/admin/export?scope=dashboard&dashboardUuid=invalid-uuid-format`
- THEN the system MUST return HTTP 400 with error message `"Invalid dashboard UUID format"`

@e2e exclude covered by tests/Unit/Controller/AdminControllerExportImportTest.php::testExportDashboardRejectsInvalidUuidFormat (phpunit: status 400 and the exact message)

#### Scenario: dashboardUuid parameter required for scope=dashboard
- GIVEN an admin calls `POST /api/admin/export?scope=dashboard` (missing dashboardUuid)
- THEN the system MUST return HTTP 400 with error message `"dashboardUuid parameter is required when scope=dashboard"`

@e2e exclude covered by tests/Unit/Controller/AdminControllerExportImportTest.php::testExportDashboardRequiresUuid (phpunit: status 400 and the exact message)

### Requirement: REQ-EXIM-003 Site Scope Export

An admin MUST be able to export all dashboards in the instance in a single operation. The export MUST include all personal, admin_template, and group_shared dashboards, plus all metadata field definitions and assets.

#### Scenario: Site export includes all dashboard types
- GIVEN the instance contains personal dashboards, admin templates and group_shared dashboards
- WHEN a Nextcloud admin exports the site, from the admin page or `POST /api/admin/export?scope=site`
- THEN the archive MUST contain one `dashboards/<uuid>.json` for every dashboard in the instance, of every one of those three types
- AND the manifest `dashboardCount` MUST equal the number of dashboard files in the archive
- AND every dashboard file MUST be readable and carry its uuid, name and widgets
- NOTE: This scenario used to read "5 personal, 2 admin templates and 1 group_shared, so dashboardCount MUST be 8". No test can arrange exactly that on an instance it shares with other suites' fixtures, and demanding it would measure those fixtures rather than the export. What it is about is that a site export leaves no dashboard out and that the manifest agrees with the archive, which is what is now written and tested.
- NOTE: The metadata field definitions this scenario also asked for are REQ-EXIM-006 and are not implemented.

#### Scenario: Empty instance site export
- GIVEN an instance with no dashboards
- WHEN an admin calls `POST /api/admin/export?scope=site`
- THEN the system MUST return HTTP 200 with a valid ZIP
- AND the manifest MUST declare `dashboardCount: 0`
- AND the `dashboards/` directory MUST be empty (or absent)

@e2e exclude Needs an instance with no dashboards at all; the e2e suite shares its instance with every other spec's fixtures, and emptying it would destroy their data. Pinned by ExportServiceTest::testEmptySiteExportIsAValidArchiveWithNoDashboards.

#### Scenario: Memory efficiency for large site exports
- GIVEN an instance with 1000+ dashboards
- WHEN an admin calls `POST /api/admin/export?scope=site`
- THEN the system MUST NOT buffer the entire ZIP in memory
- AND the system MUST stream the ZIP data to the response body
- AND peak memory usage MUST NOT exceed 100 MB (independent of dashboard count)
- NOTE: Implementation MUST use streaming writes via ZipArchive or equivalent

@e2e exclude A load measurement, not a browser behaviour: it needs 1000+ dashboards and a memory profile. The archive is built on disk with ZipArchive and streamed (change tasks 8.1 and 8.3), but the 100 MB bound has never been measured — task 8.2 was deferred and is still open.

### Requirement: REQ-EXIM-004 Import Endpoint

An admin MUST be able to import a previously exported ZIP archive into the same or a different LaunchPad instance. The import process MUST validate the ZIP structure, create or update dashboards, handle collisions, and return a summary of imported/skipped records.

Each imported widget MUST arrive as it was exported, apart from what names the exporting instance. Its `content` (a text widget's text, the register an object-list reads, the widget an nc-widget proxies), its `customTitle`, `customIcon`, `styleConfig`, grid position, and for a tile its `tileType` and every tile field MUST be carried. Fields that point at a row or a workflow on the exporting instance MUST NOT be carried: `id`, `dashboardId`, `templatePlacementId`, `isCompulsory` (with one exception, an admin template: REQ-EXIM-012), the `acknowledgement*` fields and `announcementKey`. One builder (`PlacementPayloadHydrator`) does this for every path that reads an archive: this import, the store install that feeds it, and the bundled showcase installer.

The import result MUST name each dashboard it created: `dashboards` is a list of `{sourceUuid, uuid, id}`, where `sourceUuid` is the UUID in the archive. The HTTP response keeps its three fields.

An imported dashboard and each imported placement MUST be written with `created_at` and `updated_at` set to the time of the import. Both columns are NOT NULL on both tables.

**Why this was written down.** Until the fix the importer set neither timestamp, so on any database that enforces NOT NULL the dashboard insert failed and the dashboard was reported as skipped: no import had landed a dashboard at all (measured on PostgreSQL, SQLSTATE 23502 on `created_at`). Behind that, the importer kept only each widget's grid, style and title, so even a landed dashboard would have lost every widget's configuration and every tile's identity. The store install path hands its payload to this importer, so store installs failed the same way. The unit tests mocked the mapper and saw neither.

#### Scenario: An exported dashboard imported again keeps every widget's configuration
- GIVEN a dashboard whose widgets are configured: a text widget with text, an object-list with a register and schema, an nc-widget proxying `tasks`, and a tile with its type, icon, colours and link
- WHEN an admin exports it and imports the archive through the admin page
- THEN every imported widget MUST carry the content, title, icon, style and tile fields it was exported with
- AND the imported text widget MUST render its text

#### Scenario: A dashboard installed from a store arrives with its widgets configured
- GIVEN a registry template whose dashboard carries configured widgets
- WHEN an admin installs it from the store
- THEN each placement MUST carry the `content` the template declared

@e2e exclude Needs a second, publishing instance to install from, which neither CI nor the dev environment has; pinned by StoreServiceTest::testAStoreInstallArrivesWithItsWidgetsConfigured, which runs the real importer behind the store.

#### Scenario: Import valid ZIP creates new dashboards
- GIVEN a valid `launchpad-export-v1.zip` with 3 dashboards
- WHEN an admin calls `POST /api/admin/import` with the ZIP file (multipart/form-data, file field)
- THEN the system MUST return HTTP 200 with JSON response:
  ```json
  {
    "importedDashboardCount": 3,
    "skippedDashboardCount": 0,
    "errors": []
  }
  ```
- AND all 3 dashboards MUST be created in the instance with fresh UUIDs (by default)

#### Scenario: Missing manifest.json fails import
@e2e exclude covered by PHPUnit tests/Unit/Service/ImportServiceManifestValidationTest.php (testAnArchiveWithoutAManifestImportsNothing: the exact message and no dashboard inserted); seen failing when the message was changed. The HTTP 400 mapping is the controller's.
- GIVEN a ZIP archive without manifest.json
- WHEN an admin calls `POST /api/admin/import` with the ZIP
- THEN the system MUST return HTTP 400 with error message `"manifest.json not found in archive"`
- AND no dashboards MUST be imported

#### Scenario: Invalid JSON in dashboard file skips that dashboard
- GIVEN a ZIP with 3 dashboards, one of which has corrupt `dashboards/<uuid>.json`
- WHEN admin imports the ZIP
- THEN the system MUST return HTTP 200 (partial success)
- AND the response MUST include `importedDashboardCount: 2, skippedDashboardCount: 1`
- AND the `errors` array MUST identify the corrupt dashboard by the archive entry that failed, for example `dashboards/<uuid>.json is not valid JSON`, with its `uuid` taken from that file name
- AND the other 2 valid dashboards MUST be imported

#### Scenario: Import multipart file upload
- GIVEN an admin prepares multipart/form-data POST with `file` field set to the ZIP archive
- WHEN they send `POST /api/admin/import` with Content-Type `multipart/form-data`
- THEN the system MUST extract the file from the multipart data
- AND proceed with ZIP validation and import

### Requirement: REQ-EXIM-005 UUID Collision Handling on Import

When importing dashboards with preserved UUIDs, the system MUST detect and report UUID collisions. By default, imported dashboards receive fresh UUIDs; an optional query parameter allows collision-aware imports to fail on conflict.

#### Scenario: Fresh UUIDs by default (safe re-import)
- GIVEN a ZIP from a previous export of the same instance, containing dashboard with uuid `abc-123`
- AND that dashboard uuid already exists in the instance
- WHEN admin calls `POST /api/admin/import?preserveUuids=false` (or omits the parameter)
- THEN the system MUST assign a new UUID to the imported dashboard
- AND the import MUST succeed with `importedDashboardCount: 1`
- AND the instance now has both: the original `abc-123` dashboard and the newly imported dashboard with a different UUID

#### Scenario: Preserve UUIDs with collision detection
@e2e exclude covered by PHPUnit tests/Unit/Service/ImportServiceUuidCollisionTest.php (testACollisionNamesTheDashboardAndTheWayOut: the `uuidCollision` error with the uuid and the advice, nothing imported) and ImportServiceTest::testImportDashboardPreservingUuidsCollision; seen failing when the collision check was bypassed. The HTTP 409 mapping is the controller's.
- GIVEN a ZIP with dashboard uuid `abc-123`
- AND that uuid already exists in the instance
- WHEN admin calls `POST /api/admin/import?preserveUuids=true`
- THEN the system MUST return HTTP 409 Conflict with JSON:
  ```json
  {
    "importedDashboardCount": 0,
    "skippedDashboardCount": 0,
    "errors": [
      {
        "type": "uuidCollision",
        "dashboard": "abc-123",
        "message": "Dashboard with UUID abc-123 already exists. Use preserveUuids=false to assign new UUIDs."
      }
    ]
  }
  ```
- AND no dashboards MUST be imported

#### Scenario: Multiple UUID collisions reported together
@e2e exclude covered by PHPUnit tests/Unit/Service/ImportServiceUuidCollisionTest.php (testEveryCollisionIsListedAndNothingIsImported: five dashboards, three existing, all three listed and no insert); seen failing when the collision check was bypassed and when only the last collision was kept.
- GIVEN a ZIP with 5 dashboards, 3 of which have UUIDs that exist in the instance
- WHEN admin calls `POST /api/admin/import?preserveUuids=true`
- THEN the system MUST return HTTP 409 with all 3 collisions listed in `errors`
- AND no dashboards MUST be imported (all-or-nothing on collision)

#### Scenario: preserveUuids parameter default is false
- GIVEN an admin calls `POST /api/admin/import` without specifying `preserveUuids`
- WHEN the import includes dashboards with existing UUIDs
- THEN the system MUST behave as if `preserveUuids=false` (assign fresh UUIDs)

@e2e exclude The admin page always sends the switch's state, so a browser cannot omit the parameter; only a direct caller can. The default lives on the controller signature and is pinned by AdminControllerExportImportTest::testImportDefaultsToFreshUuids.

### Requirement: REQ-EXIM-006 Metadata Field Collision Handling

@e2e exclude Not implemented, so there is nothing to drive. The export writes `metadata-fields.json` as an empty list and every dashboard's `metadataFieldAssignments` as `[]`; the import never reads that file; `ImportService::ERR_FIELD_TYPE_MISMATCH` has been declared and unused since the first commit. Change tasks 2.4, 2.5, 3.1, 9.6 and 9.7 were deferred and never picked up. Their stated reason (no MetadataFieldMapper on the parent stack) is now stale: lib/Db/MetadataFieldMapper.php exists.

When importing dashboards that reference metadata fields, the system MUST detect field collisions by key. If a collision occurs with the same field type, reuse the existing field; if types differ, skip the affected dashboard and report the mismatch.

#### Scenario: An export carries the metadata field definitions its dashboards use
- GIVEN dashboards that reference metadata fields
- WHEN an admin exports them, at either scope
- THEN `metadata-fields.json` MUST list every metadata field definition those dashboards use, deduplicated by key
- AND each dashboard's `metadataFieldAssignments` MUST name the fields it uses
- NOTE: This is where REQ-EXIM-001, REQ-EXIM-002 and REQ-EXIM-003 used to state the same promise in passing. It is written once, here, beside the import half that has to read it back.

@e2e exclude Asserted at the archive level: tests/Unit/Service/MetadataFieldExportTest.php::testDefinitionsAreListedOncePerKey lists each used definition once, and ExportService writes them to `metadata-fields.json` with each dashboard's `metadataFieldAssignments`. No admin control exports a chosen set of dashboards with fields, so there is nothing for an e2e to drive.

#### Scenario: Reuse existing field on key collision (same type)
- GIVEN the instance has a metadata field `{key: "department", type: "string"}`
- AND the imported ZIP contains a dashboard that references `{fieldKey: "department", type: "string"}`
- WHEN import processes the ZIP
- THEN the system MUST NOT create a duplicate field
- AND the dashboard MUST be updated to reference the existing field's ID (not the imported field ID)
- AND import MUST succeed with that dashboard counted in `importedDashboardCount`

@e2e exclude Asserted at the archive level by tests/Unit/Service/ImportServiceMetadataFieldsTest.php::testAFieldWithTheSameKeyAndTypeIsReused: no field is inserted, the value lands on the local field's id and the dashboard counts as imported.

#### Scenario: Skip dashboard on field type mismatch
- GIVEN the instance has a metadata field `{key: "priority", type: "string", id: 5}`
- AND the imported ZIP contains a dashboard that references `{fieldKey: "priority", type: "number"}`
- WHEN admin imports the ZIP
- THEN the system MUST NOT create a duplicate field
- AND the dashboard MUST be skipped (field type mismatch cannot be auto-resolved)
- AND the `errors` array MUST include: `{type: "metadataFieldTypeMismatch", fieldKey: "priority", message: "Metadata field \"priority\" exists here as type \"string\" but the archive requires type \"number\""}`
- AND the dashboard count MUST be in `skippedDashboardCount`

@e2e exclude Asserted at the archive level by tests/Unit/Service/ImportServiceMetadataFieldsTest.php::testAFieldOfAnotherTypeSkipsTheDashboard: nothing is written, the dashboard counts as skipped and the error has type `metadataFieldTypeMismatch`. The error names the field under `fieldKey` and its message names both types (tests/Unit/Service/ImportServiceMetadataFieldsTest.php asserts the text). A skipped dashboard's icon and widget files are never written: ::testASkippedDashboardStoresNoAssets.

#### Scenario: New fields created if not present
- GIVEN the imported ZIP contains a dashboard that references `{fieldKey: "custom_field", type: "string"}`
- AND `custom_field` does NOT exist in the instance
- WHEN admin imports the ZIP
- THEN the system MUST create the new field via `MetadataFieldService::create()`
- AND the dashboard MUST reference the newly created field
- AND import MUST succeed

@e2e exclude Asserted at the archive level by tests/Unit/Service/ImportServiceMetadataFieldsTest.php::testAMissingFieldIsCreated and tests/Unit/Service/MetadataFieldImportTest.php::testCreatedFieldCarriesTheArchiveDefinition. The field is created through the field mapper, not `MetadataFieldService::create()`.

#### Scenario: Field remapping preserves dashboard integrity
- GIVEN a ZIP with 2 dashboards both referencing field `{key: "team", type: "string", id: 42}`
- WHEN the ZIP is imported into an instance that already has `{key: "team", type: "string", id: 99}`
- THEN the system MUST update both dashboards' field references to use ID `99`
- AND both dashboards MUST be imported with correct field bindings

@e2e exclude Asserted at the archive level by tests/Unit/Service/ImportServiceMetadataFieldsTest.php::testTwoDashboardsSharingAFieldBothUseTheLocalId: both dashboards' values land on the local field's id.

### Requirement: REQ-EXIM-007 Asset Import and Collision Handling

Import is built by `DashboardAssetImport`, which stores each archive asset through the resource store and rewrites the dashboard references to it. The export bundles the referenced resources (`DashboardAssetExport`), so a round trip between instances carries them: tests/Unit/Service/DashboardAssetRoundTripTest.php.

When importing dashboards with asset references (icons, widget uploads), the system MUST extract and restore those assets to Nextcloud storage. On filename collision, assets MUST be renamed with a collision-suffix rather than overwriting existing files.

#### Scenario: Icons imported to Nextcloud storage
- GIVEN a ZIP with an icon file `assets/icons/dashboard-logo.png`
- AND the dashboard JSON references `"iconPath": "assets/icons/dashboard-logo.png"`
- WHEN admin imports the ZIP
- THEN the system MUST extract the PNG file from the ZIP
- AND write it to Nextcloud storage at the original path (e.g., `/admin/dashboard-icons/dashboard-logo.png` or equivalent)
- AND update the dashboard JSON to reference the new Nextcloud path

@e2e exclude No admin control exports or imports a single dashboard's icon, so this is asserted at the archive level: tests/Unit/Service/ImportServiceAssetsTest.php::testTheIconIsRestoredAndTheDashboardPointsAtIt imports a ZIP whose dashboard icon is `assets/icons/logo.png` and asserts the file is written to the launchpad resources folder and the dashboard's icon names `/apps/launchpad/resource/<stored name>`.

#### Scenario: Widget uploads imported to storage
- GIVEN a ZIP with widget upload `assets/widgets/<placement-uuid>/chart-data.csv`
- WHEN admin imports
- THEN the system MUST extract the CSV and write it to Nextcloud storage
- AND the dashboard's widget config MUST reference the new Nextcloud path

@e2e exclude Asserted at the archive level by tests/Unit/Service/DashboardAssetImportTest.php::testStoresEveryAssetFileUnderItsArchivePath (an `assets/widgets/<uuid>/` file is stored) and ::testRewritePointsReferencesAtTheStoredCopies (a nested widget config reference is rewritten). Widget uploads go through the resource store, which takes images only (png, jpg, gif, webp, sanitised svg); a file of another type, such as the CSV above, is logged and left out (::testRefusedFileIsSkippedWithAWarning), so its reference stays as it was.

#### Scenario: Asset filename collision triggers rename
- GIVEN a ZIP with icon file `assets/icons/logo.png`
- AND an existing Nextcloud file already at `/admin/dashboard-icons/logo.png`
- WHEN admin imports the ZIP
- THEN the system MUST NOT overwrite the existing file
- AND instead write the imported asset to `/admin/dashboard-icons/logo-imported-20260501T143200Z.png` (or similar collision-suffix pattern)
- AND update the dashboard JSON to reference the renamed path

@e2e exclude Asserted at the archive level by tests/Unit/Service/ImportServiceAssetsTest.php::testASecondImportNeverOverwritesTheFirstFile: every imported asset is stored under a fresh `resource_<unique id>.<ext>` name, so importing the same archive twice writes two files and the two dashboards point at different copies. The fresh name is the collision suffix.

#### Scenario: A large asset entry is refused before it is read
- GIVEN a ZIP with an asset entry whose listed size is above 5 MB
- WHEN admin imports
- THEN the system MUST skip that entry with a warning naming it, without reading it into memory
- AND the other assets and the dashboards MUST still be imported

@e2e exclude Asserted at the archive level by tests/Unit/Service/DashboardAssetImportTest.php::testAnEntryAboveFiveMegabytesIsRefusedWithoutBeingRead: the entry's bytes never reach the resource store.

#### Scenario: Missing asset in ZIP does not block dashboard import
- GIVEN a ZIP with a dashboard that references `assets/icons/missing-icon.png`
- AND that file does NOT exist in the ZIP
- WHEN admin imports
- THEN the system MUST log a warning: `"Asset not found in ZIP: assets/icons/missing-icon.png"`
- AND the dashboard MUST still be imported with the asset path left as-is (importer cannot resolve the reference, but dashboard structure is preserved)
- AND import MUST succeed (not treated as an error)

@e2e exclude Asserted at the archive level by tests/Unit/Service/ImportServiceAssetsTest.php::testAMissingIconDoesNotBlockTheImport and tests/Unit/Service/DashboardAssetImportTest.php::testMissingAssetKeepsItsPathAndWarns, which checks the warning text.

### Requirement: REQ-EXIM-008 Manifest and ZIP Validation

The import process MUST validate the ZIP structure, manifest schema, and per-dashboard JSON before committing any changes. Invalid or unsupported archives MUST be rejected with clear error messages.

#### Scenario: Reject unsupported schema version
@e2e exclude covered by PHPUnit tests/Unit/Service/ImportServiceManifestValidationTest.php (testAnUnsupportedSchemaVersionImportsNoDashboard: the refusal and no dashboard inserted) and ImportServiceTest::testAnArchiveFromANewerVersionSaysToUpgrade (the exact message, with and without the upgrade advice); seen failing when the messages were changed.
- GIVEN a ZIP with `manifest.json` containing `schemaVersion: 2`
- WHEN admin calls `POST /api/admin/import`
- THEN the system MUST return HTTP 400 with error message `"Unsupported manifest schema version: 2. Only version 1 is supported. Upgrade LaunchPad to import archives of version 2."`
- AND a version BELOW 1 MUST be refused too, without the upgrade advice: it is a broken manifest, not an older format
- AND no dashboards MUST be imported

#### Scenario: Reject manifest with invalid JSON
@e2e exclude covered by PHPUnit tests/Unit/Service/ImportServiceManifestValidationTest.php (testAManifestThatIsNotJsonIsRefused); seen failing when the message was changed. The HTTP 400 mapping is the controller's.
- GIVEN a ZIP with malformed `manifest.json`
- WHEN admin imports
- THEN the system MUST return HTTP 400 with error message `"manifest.json is not valid JSON"`

#### Scenario: Reject ZIP missing required manifest fields
@e2e exclude covered by PHPUnit tests/Unit/Service/ImportServiceManifestValidationTest.php (testAManifestWithoutRequiredFieldsNamesThem: a missing schemaVersion, a missing scope and both are each named).
- GIVEN a ZIP with `manifest.json` missing `schemaVersion` or `scope` field
- WHEN admin imports
- THEN the system MUST return HTTP 400 listing which required field(s) are missing

#### Scenario: Dashboard JSON missing required fields
@e2e exclude covered by PHPUnit tests/Unit/Service/ImportServiceManifestValidationTest.php (testADashboardWithoutANameIsSkippedUnderTheArchivesUuid: skipped, nothing inserted, error `invalidDashboard` under the archive's uuid with `Missing required field: name`); seen failing when the message was changed.
- GIVEN a ZIP with a `dashboards/<uuid>.json` missing the `name` or `uuid` field
- WHEN admin imports
- THEN the system MUST skip that dashboard
- AND report in `errors` array: `{type: "invalidDashboard", uuid: "<uuid>", message: "Missing required field: name"}`
- AND that `uuid` MUST be the one the ARCHIVE used, not a UUID the import minted while remapping
- AND other valid dashboards in the batch MUST still be imported

#### Scenario: ZIP file is not a valid ZIP archive
@e2e exclude covered by PHPUnit tests/Unit/Service/ImportServiceManifestValidationTest.php (testATextFileIsNotAZipArchive); seen failing when the message was changed.
- GIVEN an admin uploads a file that is NOT a valid ZIP (e.g., a text file)
- WHEN `POST /api/admin/import` processes the file
- THEN the system MUST return HTTP 400 with error message `"Uploaded file is not a valid ZIP archive"`

### Requirement: REQ-EXIM-009 Schema Versioning and Migration Path

The export format MUST support forward-compatible versioning. Only `schemaVersion: 1` is implemented now; the spec MUST document migration semantics for future versions.

#### Scenario: Current version is schemaVersion 1
- GIVEN an export created by the current LaunchPad version
- WHEN the export ZIP is generated
- THEN the manifest MUST contain `schemaVersion: 1`

@e2e exclude covered by tests/Unit/Service/ExportServiceTest.php::testManifestStructure and ::testExportDashboardProducesValidArchive (phpunit: the generated archive's manifest.json has schemaVersion 1)

#### Scenario: Version 2 migration path documented
- GIVEN that a future version of LaunchPad might export `schemaVersion: 2`
- WHEN the specification is updated
- THEN the migration process MUST be documented in a future ADR or spec change (e.g., `ADR-XXX: Dashboard Export Schema v2`)
- AND the importer MUST refuse `schemaVersion: 2` on v1-only instances with HTTP 400
- AND migration tooling (if needed) MUST be provided in a separate change proposal

@e2e exclude A documentation and process requirement: it asks for a future ADR and for migration tooling in a separate change proposal, neither of which a test can observe. Its one behavioural clause, that a v2 archive is refused with HTTP 400, is covered under REQ-EXIM-008.

#### Scenario: Version mismatch does not corrupt existing data
- GIVEN an instance running export/import for `schemaVersion: 1`
- WHEN an unsupported `schemaVersion: 2` ZIP is encountered
- THEN the import MUST fail cleanly (HTTP 400)
- AND the instance database MUST remain unchanged
- AND the user MUST be instructed to upgrade LaunchPad if they need to import v2 archives

@e2e exclude covered by tests/Unit/Service/ImportServiceManifestValidationTest.php::testANewerSchemaVersionIsRefusedWithUpgradeAdvice and ::testAnUnsupportedSchemaVersionImportsNoDashboard (phpunit: a version 2 archive is refused with the upgrade advice and no dashboard is inserted or updated); the HTTP 400 mapping is the controller's catch of InvalidArgumentException, not asserted for this case

### Requirement: REQ-EXIM-010 CLI Commands for Export and Import

@e2e exclude `occ` commands have no browser surface. They are implemented in lib/Command/ExportCommand.php and lib/Command/ImportCommand.php, and their output strings and exit codes are pinned by tests/Unit/Command/ExportCommandGoldenTest.php and ImportCommandGoldenTest.php.

Administrators MUST be able to export and import dashboards via command-line interface for automation, backup scripting, and disaster recovery workflows.

#### Scenario: Export all dashboards via CLI
@e2e exclude covered by PHPUnit tests/Unit/Command/ExportCommandGoldenTest.php (testSiteArchive: exit 0, `Exported 5 dashboards to <path>`, the entries of the archive).
- GIVEN an admin runs `php occ launchpad:export --scope=site --output=/tmp/launchpad-backup.zip`
- THEN the command MUST create a ZIP archive at `/tmp/launchpad-backup.zip`
- AND the command output MUST display: `"Exported N dashboards to /tmp/launchpad-backup.zip"`
- AND the command exit code MUST be `0` (success)

#### Scenario: Export single dashboard via CLI
@e2e exclude covered by PHPUnit tests/Unit/Command/ExportCommandGoldenTest.php (testSingleDashboardArchive: exit 0, `Exported 1 dashboard to <path>`, one dashboard in the archive).
- GIVEN an admin runs `php occ launchpad:export --scope=dashboard --dashboard-uuid=<uuid> --output=/tmp/single-dashboard.zip`
- THEN the command MUST create a ZIP with that single dashboard
- AND the output MUST display: `"Exported 1 dashboard to /tmp/single-dashboard.zip"`

#### Scenario: CLI export missing required parameters
@e2e exclude covered by PHPUnit tests/Unit/Command/ExportCommandGoldenTest.php (testRefusals: exit 1 and `--output parameter is required`).
- GIVEN an admin runs `php occ launchpad:export --scope=site` (missing --output)
- THEN the command MUST return exit code `1` (error)
- AND the command output MUST display: `"--output parameter is required"`

#### Scenario: Import via CLI with default settings
@e2e exclude covered by PHPUnit tests/Unit/Command/ImportCommandGoldenTest.php (testImportCommandOutput: the service is called with `preserveUuids` false and the output is `Imported 3 dashboards, skipped 1, errors: 2`).
- GIVEN an admin runs `php occ launchpad:import --file=/tmp/launchpad-backup.zip`
- THEN the command MUST import the ZIP with `preserveUuids=false` (default)
- AND the output MUST display: `"Imported N dashboards, skipped M, errors: E"`

#### Scenario: Import via CLI with UUID preservation
@e2e exclude covered by PHPUnit tests/Unit/Command/ImportCommandGoldenTest.php (testImportCommandOutput: with `--preserve-uuids` the service is called with `preserveUuids` true, and a collision exits 1 and lists each one). The output is `UUID collisions detected (--preserve-uuids):` followed by one ` - <message>` line per collision, the message being the import service's own, which already says to use `preserveUuids=false`.
- GIVEN an admin runs `php occ launchpad:import --file=/tmp/launchpad-backup.zip --preserve-uuids`
- THEN the command MUST import with `preserveUuids=true`
- AND if collisions are detected, the command MUST exit `1` and the output MUST list them, one per line, each with the import's message (`Dashboard with UUID abc-123 already exists. Use preserveUuids=false to assign new UUIDs.`)

#### Scenario: CLI import file not found
@e2e exclude covered by PHPUnit tests/Unit/Command/ImportCommandGoldenTest.php (testImportCommandOutput: exit 1 and `File not found: /no/such.zip`, and the import service is never called).
- GIVEN an admin runs `php occ launchpad:import --file=/nonexistent/file.zip`
- THEN the command MUST return exit code `1`
- AND the output MUST display: `"File not found: /nonexistent/file.zip"`

### Requirement: REQ-EXIM-011 Atomic Import Transactions and Memory Efficiency

Each dashboard import MUST be wrapped in a database transaction to ensure consistency. Site exports with 1K+ dashboards MUST use streaming to avoid memory exhaustion.

#### Scenario: Dashboard import is transaction-wrapped
- GIVEN the import process is importing a single dashboard with 5 widgets
- WHEN a widget save fails mid-transaction
- THEN the system MUST roll back the entire dashboard (widgets, metadata field assignments, etc.)
- AND the dashboard MUST NOT partially exist in the database
- AND the error MUST be reported in the `errors` array

@e2e exclude Needs a widget insert to fail in the middle of a dashboard, which no uploaded archive can force: whatever the file contains, the importer builds rows the database accepts. Pinned by ImportServiceTest::testPartialFailureRollsBackOneDashboard.

#### Scenario: Partial import on multi-dashboard failure
@e2e exclude covered by PHPUnit tests/Unit/Service/ImportServiceBatchIsolationTest.php (testOneFailingDashboardOfTenDoesNotStopTheOthers: ten dashboards, the fifth failing while its widgets are saved, ten transactions, nine commits, one rollback, `importedDashboardCount` 9, `skippedDashboardCount` 1, the error under `uuid-5`); seen failing without the rollback and with the failure rethrown. A corrupt dashboard file is a separate case, covered by ImportServiceTest::testACorruptDashboardFileIsNamedInTheError.
- GIVEN a ZIP with 10 dashboards, where dashboard #5 has corrupt widget JSON
- WHEN import processes the batch
- THEN dashboards #1-4 and #6-10 MUST be successfully imported (within their own transactions)
- AND dashboard #5 MUST be skipped with an error message
- AND the final response MUST show `importedDashboardCount: 9, skippedDashboardCount: 1`

#### Scenario: Site export with 1000+ dashboards uses streaming
- GIVEN the instance contains 1000 dashboards
- WHEN an admin calls `POST /api/admin/export?scope=site`
- THEN the system MUST NOT build the entire ZIP in memory
- AND the ZIP output MUST be streamed to the HTTP response in chunks
- AND peak memory usage MUST remain under 100 MB

@e2e exclude The same load measurement as REQ-EXIM-003's memory scenario: 1000 dashboards and a memory profile, which change task 8.2 deferred and nobody has measured since.

#### Scenario: Streaming preserves response stream integrity
- GIVEN an export of 500 dashboards is being streamed
- WHEN the response body is transmitted to the client
- THEN the resulting ZIP file on disk MUST be valid and extractable
- AND the manifest and all dashboard files MUST be intact

@e2e exclude Needs 500 dashboards. That the streamed archive arrives valid and extractable, with its manifest and every dashboard file intact, is asserted at this instance's size by tests/e2e/dashboard-site-export.spec.ts.

### Requirement: REQ-EXIM-012 An admin template travels with its definition

When the imported dashboard has `type: "admin_template"`, the import MUST carry what makes it that template:

- each widget's `isCompulsory` flag. On a template the flag is part of the definition every copy is made from. On any other dashboard it stays an administrator's push on one instance and MUST NOT be carried (REQ-EXIM-004).
- `templateCategory` and `templateDescription`.
- no owner: `userId` MUST be null, as for a template made on the Templates page. It MUST NOT become the user who ran the import.

`targetGroups` and `permissionLevel` already travel (REQ-EXIM-004). `isDefault` MUST still be imported as 0: making a template the default for everyone stays an explicit act on the receiving instance. `templatePreviewImage` is not carried, because asset import is not built (REQ-EXIM-007).

**Why this was written down.** A template exported from one instance and imported on another arrived with every compulsory widget made optional, without its category and description, and owned by the importing administrator. Nothing reported it. For a template whose point is its compulsory widgets, the import produced a different template.

#### Scenario: A template exported and imported again is the same template
- GIVEN an admin template with eight widgets, two of them compulsory, a category and a description
- WHEN an administrator exports it with `launchpad:export --scope=dashboard` and imports the archive on another instance with `launchpad:import`
- THEN the imported dashboard MUST be an admin template with no owner
- AND its name, description, grid columns, permission level, target groups, category and template description MUST equal the exported ones
- AND each of its widgets MUST equal the exported widget in type, position, size, title, style, content and `isCompulsory`
- AND it MUST NOT be the default template

@e2e exclude Needs two instances, which neither CI nor the dev environment has. Pinned by ShippedTemplateServiceTest::testTheShippedTemplateSurvivesExportAndImport, which runs the real exporter and the real importer on a real archive.

#### Scenario: A compulsory flag on a personal dashboard stays behind
- GIVEN a personal dashboard with a widget an administrator made compulsory
- WHEN it is exported and imported
- THEN the imported widget MUST NOT be compulsory

@e2e exclude covered by ImportServiceTest::testCompulsoryIsCarriedForATemplateOnly (phpunit): a personal (user) dashboard imports its widget with isCompulsory 0

