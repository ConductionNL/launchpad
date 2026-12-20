# Tasks: organisation-default-is-a-normal-dashboard

- [x] 1. OpenSpec change: proposal, design, spec deltas.
- [x] 2. Migration: `AdminTemplateMigration` + `occ launchpad:migrate-admin-templates [--dry-run]`, unit tests for
      every row of the design table, idempotency and dry run.
- [x] 2b. Run the migration once on upgrade (repair step after the code paths of task 3 are gone).
- [x] 3. Resolution: drop the template rung from `resolveRoleLayoutOrDefaultGroupDashboard` and the page shell's
      `resolveTemplateOrGroupShared`; one order for both. Tests: the list and `/apps/launchpad` agree.
- [x] 4. Gallery: `admin_template` rows are offered as starting points only; "use template" creates a normal dashboard.
  - [x] 4a. More → New from a template opens the gallery (`TemplateGalleryModal`); Use this template forks the template
        into a normal personal dashboard named after it (REQ-TMPL-025). Vitest; strings in all 36 locales.
  - [x] 4b. `template-reaches-member.spec.ts` drives the gallery route (no copy on open; member uses it; outsider is
        not offered it and gets 404 on a fork by uuid). Not yet run in Playwright.
  - [x] 4c. Move the other first-visit e2e suites (`admin-templates-distribution`, `permissions`,
        `admin-templates-resync*`, `role-feature-permissions`, `support/adminTemplates.ts`) to the gallery route or to
        REMOVED requirements (REQ-TMPL-005 / -021 hand-out rules), and run them on Nextcloud 35. The re-sync and
        permission suites act on copies made the pre-change way (`legacyCopy`, design "Copies stay"); permission probes
        choose the copy as start dashboard. role-feature-permissions picks stand-ins the card library lists (an
        older-type widget such as Teams is not offered while the legacy bridge is off, #3781). On NC 35: resync 13/13,
        resync-async 1/1, permissions 19/19, role-feature-permissions 28/28.
- [x] 5. Portal-only users: `portal_groups` config, no dashboard, no navigation entry.
- [x] 7. The default badge sits on what `/apps/launchpad` opens (pin, else `startUuid`).
- [x] 6. Remove dead code: `adminTemplateAccessLevel`, `ApplicableTemplatePicker` as a server of live dashboards, the
      admin-template UI in settings. Admin settings "Groepsdashboards" sets organisation and group defaults (board in
      design-system first).
  - [x] 6a. Backend: `ApplicableTemplatePicker` and `TemplateService::getApplicableTemplate` removed (nothing served
        live any more; the gallery and its fork use `TemplateAudience`). An admin template is read by Nextcloud admins
        only, at its own level capped at add_only; members of its target groups fork it without reading it.
        `TemplateService` loses its unused `AdminTemplateService` and `IAppConfig`, `PermissionService` its `IAppConfig`.
  - [x] 6b. Settings UI (boards amended first: design-system#1581, LpAdminGroupDashboards + LpAdminTemplates). The
        template editor loses "Set as default template" and the Templates tab its Default badge and says templates
        are starting points. Groepsdashboards names each group's default in a Default column, calls the `default`
        row "Whole organisation" and says a group dashboard is a normal dashboard whose default opens first.
        Targeting stays: it decides who is offered the template in the gallery (REQ-TMPL-018). Strings in all 36
        locales (plus the two tile-editor strings main carried in en.json only).
- [x] 8. Verify live on Nextcloud 35: migration result, list and `/apps/launchpad` agree, portal-only user.
  - [x] 8a. NC 35.0.4 sqlite, three shipped templates (targeted, untargeted default, untargeted plain): the dry run and
        the run agree (group dashboard + default of its group; organisation default; gallery template stays), a second
        run reports nothing to migrate. A group member's list badges the dashboard `/apps/launchpad` opens.
  - [x] 8b. Portal-only user: `GET /api/dashboard` 404, no Launchpad navigation entry, and (fixed here)
        `GET /api/dashboards/visible` lists nothing, so the switcher no longer offers the organisation default.
  - [x] 8c. A portal-only user who opens `/apps/launchpad` by URL gets a plain "Launchpad is not available for your
        account." page (`templates/not-available.php`, no workspace, no create button, no tour), and
        `PermissionService::canCreateDashboard` refuses them, so `POST /api/dashboard` answers 403 and MCP refuses too.
        Unit: `PortalOnlyNoWorkspaceTest`. String in all 36 locales.
        Live on NC 35.0.4 sqlite (`portal_groups` = `["portal-residents"]`, personal dashboards allowed): the resident's
        `/apps/launchpad` is the not-available page and their create answers 403; a staff colleague's create answers 201.
        Task 9 live: an admin's group-route PUT with `icon` + `themeAccent` answers 200 and stores both.
- [x] 9. Admin can set a group dashboard's icon (coordinator, 20 Dec 14:39Z): `PUT /api/dashboards/group/{gid}/{uuid}`
      takes `icon` and the look fields the owner route takes (`themeAccent`, `themeBackgroundColor`,
      `themeBackgroundResource`, `customCss`), validated by the same `applyDashboardUpdates`. Unit:
      `testUpdateGroupPassesTheIconAndTheLook`.
