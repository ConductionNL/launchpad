# Design

`defaultFor` writes `default_dashboard_uuid` for the named user (DemoSeedDashboards::applyAudience), step 1 of the
resolution chain (REQ-DASH-018). It wins over the template rung, the group steps and the organisation start page. A user
who later picks another start dashboard keeps that choice: the seed only runs when the demo image is built.

Alternatives rejected:
- Making the start page match LpDepartment, LpManagement and LpIntranet: those boards draw other pages.
- Setting `admin_settings.group_order`: an instance-wide setting, it would change every other group on the instance.
