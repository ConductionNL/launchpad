# ADR-004: Local tables for the shell, an exception to the OpenRegister data rule

- **Status:** Proposed
- **Date:** 2026-12-01
- **Sunset:** 2027-06-30
- **Gate 23 rules:** or-capability:local-tables
- **Deciders:** Ruben van der Linde
- **Scope:** launchpad, every table under `lib/Db/` and `lib/Migration/`
- **References:** hydra ADR-128 (data layer: OpenRegister owns the data and the capabilities), Decision 2. Hydra gate-23, row "`lib/Db/` without an exception ADR". `docs/architecture.md`, "Runtime-only OR consumption policy". ADR-002 and ADR-003 of this repository.

## Context

Hydra ADR-128 says all domain data lives in OpenRegister. An app that keeps its own tables in `lib/Db/` needs an app-local exception ADR. That ADR names the tables, the hard requirement OpenRegister cannot meet, the OpenRegister capabilities the app builds itself, and how drift is bounded. ADR-128 lists launchpad as a recognised exception class: a shell app that must work without OpenRegister installed.

Launchpad is the dashboard and launcher shell of a Nextcloud instance. It must install, boot and work on an instance with no OpenRegister. `appinfo/info.xml` declares no OpenRegister dependency on purpose. Every OpenRegister call is feature-detected first (`docs/architecture.md`). If dashboards, tiles and widget placements lived in OpenRegister, launchpad would show nothing without it.

## Decision

Launchpad keeps the data its shell needs in its own tables, created by its own migrations in `lib/Migration/`. This is a whole-app exception under ADR-128 Decision 2, for the tables listed below only.

### The tables

All tables carry the prefix `launchpad_`. The entity and mapper classes live in `lib/Db/`.

**Dashboards**

| Table | Entity | Holds |
|---|---|---|
| `launchpad_dashboards` | `Dashboard` | A dashboard: owner, type, group, layout and permission level. |
| `launchpad_widget_placements` | `WidgetPlacement` | A widget's place on a dashboard grid. |
| `launchpad_conditional_rules` | `ConditionalRule` | Rules that show or hide a placed widget. |
| `launchpad_tiles` | `Tile` | Custom launcher tiles. |
| `launchpad_personal_layers` | `PersonalLayer` | A user's personal layer over a shared dashboard. |
| `launchpad_dash_versions` | `DashboardVersion` | Version snapshots of a dashboard. |
| `launchpad_dash_translations` | `DashboardTranslation` | A dashboard in another language. |
| `launchpad_dashboard_locks` | `DashboardLock` | Who is editing a dashboard now. |
| `launchpad_dashboard_shares` | `DashboardShare` | A dashboard shared with a user or group. |
| `launchpad_public_shares` | `PublicShare` | A public link to a dashboard, with a password hash. |
| `launchpad_kiosk_playlists` | `KioskPlaylist` | Dashboards shown in turn on a kiosk screen. |
| `launchpad_dash_reactions` | `DashboardReaction` | Emoji reactions on a dashboard. |
| `launchpad_meta_fields` | `MetadataField` | Metadata fields an administrator defines for dashboards. |
| `launchpad_meta_values` | `MetadataValue` | The value of a metadata field on a dashboard. |

**Roles and settings**

| Table | Entity | Holds |
|---|---|---|
| `launchpad_admin_settings` | `AdminSetting` | Launchpad's admin settings, as key and value. |
| `launchpad_role_assignments` | `RoleAssignment` | Launchpad roles given to users and groups. |
| `launchpad_role_feat_perms` | `RoleFeaturePermission` | Which widgets a group may place. |
| `launchpad_role_layout_def` | `RoleLayoutDefault` | The starting layout of a new dashboard per group. |

**Intranet content**

| Table | Entity | Holds |
|---|---|---|
| `launchpad_announcements` | `Announcement` | News items and notices. |
| `launchpad_ann_follows` | `AnnouncementFollow` | Categories a user follows. |
| `launchpad_ann_receipts` | `AnnouncementReceipt` | When a reader saw and confirmed an announcement. |
| `launchpad_acknowledgements` | `Acknowledgement` | Older read receipts of mandatory announcements, carried over to `launchpad_ann_receipts` by `Version002024Date20261127160000`. |
| `launchpad_catalogue_apps` | `CatalogueApp` | Apps an administrator approved for the app catalogue. |
| `launchpad_app_requests` | `AppRequest` | A user's request for an app the catalogue lacks. |
| `launchpad_profile_values` | `ProfileValue` | Values of a person's profile fields. |

**Caches and counters**

| Table | Entity | Holds |
|---|---|---|
| `launchpad_feed_cache` | `FeedCache` | Fetched RSS and Atom feeds. |
| `launchpad_dashboard_views` | `DashboardView` | Dashboard views, counted per time bucket. |
| `launchpad_tile_clicks` | `TileClick` | Tile clicks, counted per time bucket. |

These 28 tables are the full list. `launchpad_feed_tokens` was dropped in `Version002003Date20260620000000`. A table that is not in this list needs this ADR amended first.

Classes in `lib/Db/` without a table of their own (query helpers over the tables above): `AcknowledgeablePlacementQueries`, `AdminSettingKey`, `AnnouncementLikes`, `CleanupResult`, `ColumnMatchQueries`, `ContainerChildKeys`, `DashboardUuidCondition`, `GroupIdFilter`, `OrphanRowQueries`, `ProfileFieldValues`. `SettingDelegations` reads Nextcloud's own `authorized_groups` table.

### Capabilities launchpad builds itself

| Capability | Where | Why not OpenRegister's |
|---|---|---|
| Access control | `PermissionService`, `RoleFeaturePermissionService` (ADR-002) | They guard launchpad's own tables, with OpenRegister absent. |
| Settings storage | `launchpad_admin_settings` | Launchpad runs without OpenRegister. |
| Versions and locks | `launchpad_dash_versions`, `launchpad_dashboard_locks` | Same reason. |
| Search | `lib/Search/LaunchPadSearchProvider.php` | Same reason. |
| Export and import | `ImportService`, `ConfluenceImportService` | Same reason. |

### What still goes through OpenRegister

Features that are optional and only work when OpenRegister is enabled. They are read and written through OpenRegister's `ObjectService` in the `launchpad` register, never through a launchpad table:

- embed objects: `embed_token`, `tenant_theme`, `embed_usage_event`, `signing_key` (`lib/Service/Embed/EmbedObjectStore.php`, register file `lib/Settings/register.d/embedded-analytics.json`);
- scheduled exports: `scheduled_export`, `render_target`, `recipient`, `scheduled_export_run` (`lib/Service/ScheduledExport/ExportObjectStore.php`);
- the v2 runtime manifest, from `dashboard` objects (`lib/Controller/ManifestController.php`);
- the MCP tools and OpenRegister-backed widgets.

A new feature that only works with OpenRegister stores its data there, not in a new table.

### Drift

- The counter tables (`launchpad_dashboard_views`, `launchpad_tile_clicks`) also fit ADR-128's telemetry class. That class asks for a measurement. Launchpad relies on the shell class instead, so no measurement is owed while that class holds.
- The intranet content tables (announcements, the app catalogue, profile values) are content, not shell layout. They are covered because launchpad shows them without OpenRegister. If launchpad ever requires OpenRegister, they move first.
- Dashboards have two homes. The tables above hold them, and the register also declares a `dashboard` schema that the v2 manifest reads. One of the two should go.
- `launchpad_admin_settings` holds app configuration in a table. ADR-128 puts app configuration in `IAppConfig`. It should move there.
- `lib/Service/StorageReport/StorageFigures.php` counts rows in OpenRegister's `openregister_objects` table with direct SQL. That reads another app's storage. It should go through OpenRegister's published interface.

## When this ends

The exception holds while launchpad must work without OpenRegister. If launchpad comes to require OpenRegister, its tables move to the `launchpad` register and this ADR is withdrawn. Review when a table is added to or removed from `lib/Migration/`. The sunset date forces the question to be asked again by then.
