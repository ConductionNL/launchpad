# Report definitions become templates of the apps that own their data

## Why

Launchpad runs a second report engine: `ReportApiController`, `ReportLibrary`,
`ReportDefinitions`, `ObjectRows` and `AreaAggregation` read the definitions in
`lib/Settings/reports.json` and count objects themselves. OpenRegister's report
engine now does the same work (relation paths, metrics, json output and
templates as a widget data source), so Ruben ruled that launchpad's copy goes.
Story: ConductionNL/launchpad#4749.

## What changes

Every definition in `lib/Settings/reports.json` becomes a template (a seed object
in OpenRegister's `report-templates` register) in the app that owns the register
it reads:

| Definition | Reads | Owner | Template |
| --- | --- | --- | --- |
| `open-cases-by-handler` | `dossiq` / `case`, `isFinalStatus: false`, count per `assignee` | Dossiq | `dossiq-open-cases-by-handler`: one grouped section, `groupBy` `assignee`, `metric` `count`, filter `isFinalStatus: false`, no date field (open cases of any age) |
| `cases-per-area` | `dossiq` / `case`, count per `district` in a period of `startDate` | Dossiq | `dossiq-cases-per-area`: `dateField` `startDate`; a total section (all cases in the period), a grouped section by `district` (the cases with an empty district fall in the engine's empty group, which is the old `noLocation`), and the share of each area as a metric of its group over the total |
| `dashboards-by-type` | `launchpad` / `dashboard`, count per `type` | Launchpad | `launchpad-dashboards-by-type`: one grouped section, `groupBy` `type`, `metric` `count` |

Each template carries the old definition's title and description, so the gallery
text does not change. The empty labels (`Unassigned`, `No type`, the areas' `noLocation`) become
the section's `emptyLabel`, and the share per area its `share: true`; both are
new in the engine (ConductionNL/openregister#22266).

When the three templates have merged, a follow-up removes the engine from
launchpad: `ReportApiController`, `lib/Service/Reporting/*`, `lib/Settings/reports.json`,
the routes `/api/reports*`, their tests, and the gallery's own fetch, which
reads the templates from OpenRegister instead (`GET /api/report-templates`,
rendered through `POST /api/reports/render`). Saving a result as a dashboard
becomes a dashboard with a report widget whose data source is the template.

## Not changed

No schema changes. The figures stay equal: each template gets a parity test that
renders it on a fixture and compares the figures with what launchpad's
`ReportLibrary` gives for the same rows (story scenario "Same figures").

## Owning apps

- Dossiq: a note in its change `report-templates-from-launchpad` points here.
- Launchpad: the dashboard template ships in `lib/Settings/launchpad_register.json`
  in this change.
