# Design

`defaultFor` writes `default_dashboard_uuid` for the named user (DemoSeedDashboards::applyAudience), which is step 1 of
the resolution chain (REQ-DASH-018). It wins over the template rung and the group steps, so no admin `group_order` has
to be configured for the story, and a user who later picks another start dashboard keeps that choice (the seed only
runs at container build).

Alternative rejected: setting `admin_settings.group_order` to the kvk groups. That is an instance-wide setting, so a
seed would change the behaviour for every other group on the instance.
