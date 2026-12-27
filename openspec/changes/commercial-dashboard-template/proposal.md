# The commercial dashboard: a `commercieel` template over the generic widgets

## Why
Ruben (14 Dec 2026) approved board `conduction/LpCommercial` (with `LpCommercialPhone`) in ConductionNL/design-system
(`screens-src/conduction/README.md`, section "Het commerciële dashboard"): revenue, leads and forecast for Conduction's
own sales and management, read from pipelinq and shillinq. The board is configuration over LaunchPad's generic widgets.
The widget options it needs landed in nextcloud-vue (2.312.0-dev.133): a stat that compares with the previous period
from the same register query, a chart with further bucket sources and a previous-year line, target lines per category,
a weighted second bar in a bar list, a meter that sums segments with a target mark, an object table column of days
since a date, and an empty-state action.

## What changes
- **Chart passthrough**: `ChartHost` hands `barListWeighted`, `referenceLines` and `emptyAction` to the chart, like
  `barNorm`.
- **Hiding a widget whose app is missing** (REQ-TMPL-031): `hideWhenUnavailable` works on `chart` (its `dataSource`),
  `gauge` (its `source`, or its first segment) and `object-table` (its `source`), in the browser
  (`sourceAvailability.js`) and in the page's server answer (`HideableSourceAnswers`) alike.
- **Reader texts**: the bucket series names, the weighted bar's label, the target lines' labels, the empty-state link,
  the meter's segment names and the object table's column heads and empty text are translatable, on both sides
  (`widgetRegistry.js`, `lib/widget-text-paths.json`).
- **Shipped template `commercieel`** (REQ-TMPL-032), installed for group `conduction-medewerkers` with `--group` (the definition targets nobody, as every shipped template), never as default, Dutch with
  English beside it. The listing names the registers of meters, charts and object tables too.

## Gaps (from the README, not faked)
- The weighted forecast needs a stage-weighted value on `lead`; the meter shows invoiced plus the open pipeline value,
  and the bar list weighs per stage with the stage chances of pipeline Uitbreidingen bij klanten.
- "Prognose per maand" (invoiced plus weighted pipeline per month into the future) is not placed: a bucketed chart's
  window is the date chip or a fixed `staticRange`, and a relative future window does not exist yet.
- Won and lost now use `wonAt` and `closedAt`, which pipelinq stamps on win and lose (pipelinq#5345). A lost reason column
  is not placed yet.
- "Grootste open leads" shows no next step: the linked-object column (`columns[].via`) is not in nextcloud-vue.
- The WBSO row (15 Dec) waits on its own options (`rowSources`, `fractionOfTarget`, a month bucket over `weekISO`).
- The `secondary` figure (total in green, problem part in red) is not in nextcloud-vue; Openstaande facturen shows
  the overdue count in its caption, red when above zero.
