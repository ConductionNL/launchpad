# An organisation default is a normal dashboard, not an "admin template"

## Why
On cloud.conduction.nl `/apps/launchpad` opened the admin template "Vandaag" (type `admin_template`, served by the
template rung of `DashboardService::resolveRoleLayoutOrDefaultGroupDashboard`), while the dashboard switcher, which
never lists admin templates, showed another "Vandaag": the older `default` group dashboard at `/apps/launchpad/start`.
Two dashboards with one name, the visible one missing from the list, and the "Standaard" badge on the other. A reader
could not even read the template's widgets until a separate access fix (#4540).

Ruben (20 Dec 2026): "there should not be such a thing as an admin template functionality, admins can make normal
dashboards but assign these as the org default (so an admin template is a normal template)", and "Portal clients only
log into the portal so should not have a dashboard in nc".

## What changes
- **One kind of shared dashboard.** An admin builds a normal dashboard (owned or group-shared) and marks it as the
  default for the organisation (the reserved `default` group) or for one or more groups. No dashboard of type
  `admin_template` is ever served as a live dashboard; the template rung leaves dashboard resolution.
- **One resolution order**, the same for the page shell and `GET /api/dashboard`: the user's explicit default, their
  group's default, the organisation default, their own dashboards.
- **Templates are starting points only.** Shipped templates and "save as template" create a normal dashboard when
  used; they are never served live.
- **Migration** `occ launchpad:migrate-admin-templates [--dry-run]`, also run once on upgrade: every live admin
  template becomes a group-shared dashboard, keeping placements, publication state and permission level. Idempotent.
- **The list shows what you get**: every dashboard a user can open is in the switcher, and the default badge sits on
  the dashboard `/apps/launchpad` opens.
- **Portal clients get no Launchpad dashboard**: a user whose groups are all configured portal groups gets no
  dashboard, no organisation default, and no Launchpad navigation entry. The portal groups are app configuration.
- Admin settings: "Groepsdashboards" is where the organisation and group defaults are set; the admin-template UI and
  `adminTemplateAccessLevel` go.

## Out of scope
Releasing and deploying (the laptop does). Changes to portaliq's account model.
