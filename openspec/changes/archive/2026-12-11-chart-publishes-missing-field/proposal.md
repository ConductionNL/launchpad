# Proposal: chart-publishes-missing-field

## Why

REQ-CWF-008 "Publishing from missing field": a chart whose declaration publishes a dimension `fromField` a field its data
does not have must log a manifest-validation error and stay off the bus. `validateBusDeclarations()` already checks
`fromField` against a sample row, but `ChartHost` called it without one, so the check never ran and such a chart kept
publishing (found by the coverage lane while covering cross-widget-filter, launchpad#4082).

## What changes

- `ChartHost.dataShapeRow`: the shape of one row of the chart's data. A chart that reads a data source groups its rows by
  `dataSource.groupBy` (a field name or `{field}`); a pick publishes that field. Declarations without `fromField`
  publish whatever field is picked, so their dimension counts as present. Charts without a grouping (fixed categories)
  pass no row and are not checked, as before.
- `busCheck` passes that row; an error finding is logged with `logger.error` (the manifest-validation error), warnings
  stay warnings. `publishing` is false, so the chart is not selectable and no click publishes.

## Impact

`src/components/Widgets/Renderers/ChartHost.vue` only. No strings, no API, no seed change (the one seeded publishing chart
has fixed categories).
