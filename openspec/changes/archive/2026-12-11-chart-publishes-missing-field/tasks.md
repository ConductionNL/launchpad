# Tasks: chart-publishes-missing-field

- [x] 1. `ChartHost.dataShapeRow` + `busCheck` passes it; error findings logged as errors. Vitest
  `chartAndStatsHosts.spec.js`: "a chart publishing a field its data source does not group by stays off the bus, with a
  validation error", "a declaration without fromField, or on the grouped field, keeps the chart on the bus"; renderer +
  widgetBus suites 872/872.
- [x] 2. e2e `cross-widget-filter-manifest-warnings.spec.ts` "a chart publishing from a field its data does not have logs
  a validation error and publishes nothing" (@e2e cross-widget-filter::publishing-from-missing-field).
- [x] 3. Live: NC 34.0.7 + PostgreSQL 16, OR main: manifest-warnings 2/2; with the 50 000-object drill-down set seeded,
  cross-widget-filter.spec + cross-widget-filter-clicks.spec 15/15 (publishing charts grouped by their field stay on
  the bus).
