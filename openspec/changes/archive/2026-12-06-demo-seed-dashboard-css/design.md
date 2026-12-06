# Design

`DemoSeedDashboards::applyFields` reads `customCss` when the key is present, cleans it with
`CustomCssSanitiser::sanitise(css, dashboardScope(uuid))` and stores the CSS, or null when nothing survives. The uuid
is set before the fields are applied (new rows get it in `upsertDashboard`), so the scope always names the seeded row.
Nothing at runtime changes: `Views.vue` already applies `activeDashboard.customCss` to the active dashboard's region.

The Start dashboard reuses existing placements and options only (header, attention `layout: columns` with one column,
section-heading, calendar, recent-work, announcements `display: compact`, links `linkLayout: inline`).
