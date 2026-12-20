# Design: organisation-default-is-a-normal-dashboard

## Data model (no schema change)
The model already has what is needed:
- `type = group_shared` with `group_id = <gid>` is a dashboard shared live with one Nextcloud group;
- `group_id = 'default'` (`Dashboard::DEFAULT_GROUP_ID`) is visible to everyone: the **organisation** dashboard;
- `is_default = 1` on a group-shared row is that group's default (`clearGroupDefaults` keeps one per group).

So "organisation default" = group-shared, `group_id = 'default'`, `is_default = 1`. "Group default" = group-shared,
`group_id = <gid>`, `is_default = 1`. `admin_template` rows are gallery templates only: starting points,
never served live.

## No migration
Launchpad has not been released with live admin templates, so no instance carries rows that need converting (Ruben,
20 Dec 2026). The migration first built for this change (`AdminTemplateMigration`, `occ
launchpad:migrate-admin-templates` and its repair step) was removed again. An existing `admin_template` row stays
readable to Nextcloud admins and is offered in the gallery as a starting point; it is never served live.

## Resolution (task 3)
`resolveRoleLayoutOrDefaultGroupDashboard` loses `resolveTemplateRung`; `resolveTemplateOrGroupShared` on the page
shell likewise. The rungs become: explicit default preference, primary-group default, organisation default, own
dashboards, first visible. `ApplicableTemplatePicker` goes too: the gallery and "Use this template" decide with
`TemplateAudience` (REQ-TMPL-018), and an admin template's widgets are read by Nextcloud admins only.

## Portal-only users (task 5)
App config `launchpad.portal_groups` (JSON list of group ids, empty by default). A user whose every group is in that
list (and who is not an admin) is a portal-only user: `GET /api/dashboard` answers 404 "No dashboard available", as
for anyone with none, `GET /api/dashboards/visible` lists nothing (so the switcher offers no organisation default), the
page shell renders no default, and the navigation entry is hidden through `INavigationManager` / the app's `IAppManager`
enable check. Configuration, never a hard-coded group name. portaliq's resident accounts sit in its configured
portal group, which an admin adds to this list.

## What goes with the template rung (tasks 3 and 4)
First-visit distribution (REQ-TMPL-005 / REQ-TMPL-019: a member who owns nothing got a personal copy of the template
on `GET /api/dashboard`) leaves with the rung. The copy-based features that hung off it (compulsory widgets on a copy,
re-sync of copies, a template's permission level on its copies) keep working for copies that already exist, but no new
copy is made on a read. Task 4 adds the explicit route: "Use this template" in the gallery creates a normal dashboard.

The e2e suites that set up their fixtures through first-visit distribution move to that route in task 4:
`permissions.spec.ts`, `template-reaches-member.spec.ts`, `admin-templates-distribution.spec.ts`,
`admin-templates-resync*.spec.ts`, `role-feature-permissions.spec.ts` and `support/adminTemplates.ts`. Until then this
change stays a draft.

## Copies stay; nothing makes new ones (task 4c)
A gallery fork is a normal personal dashboard: no `basedOnTemplate`, full permission, no re-sync. Linking it to its
template would put the template's permission level and compulsory widgets back on what REQ-TMPL-025 calls a normal
dashboard, so the fork stays unlinked. Re-sync (REQ-RESYNC-*), compulsory widgets on a copy and a template's level on
its copies keep serving the copies instances already carry. Their e2e suites (`admin-templates-resync*.spec.ts`,
`permissions.spec.ts`) make such a copy on the instance with the code the hand-out called,
`TemplateService::createDashboardFromTemplate` (`support/adminTemplates.ts` `legacyCopy`), so it carries the template
link, the template's level and each placement's `templatePlacementId` and synced layout.

## Copies for a second target group
A template that targets several groups is converted in place for the first and copied for the rest. The copy takes
the working copy's widgets (`WidgetPlacementMapper::cloneToDashboard`) and the template's publication status, without
a version pointer: a dashboard published by status only serves its working copy (`PlacementReader::isUnmappedLive`).
