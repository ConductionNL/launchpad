# Object lists close with totals, show the next step and link rows and headers to another app

## Why
Board `conduction/LpToday` (ConductionNL/design-system `screens-src/conduction/LpToday.dc.html`) draws "Mijn leads"
with four things the `conduction` template could not configure (gap list of `conduction-dashboard-seed`):

1. a footer line "Open: € 58.700 · gewogen € 24.300", the open value and the value weighted by each lead's chance;
2. a column with the next step per lead ("Offerte versturen · ma 15 dec" on the board), the earliest open task of that lead;
3. rows that open the lead in pipelinq, another app;
4. the header link "Pijplijn Uitbreidingen" to one pipeline, which needs a query parameter
   (`/apps/pipelinq/pipeline?pipeline=uitbreidingen-bij-klanten`; a parallel pipelinq lane reads `?pipeline=`).

None of this is about leads. Each is a generic option of the object list, configured per placement. Procedures are
configuration: the template and the seed hold the lead specifics, the code names none.

## What changes
- **Footer sum** (`content.footerSum`, REQ-WDG-075, -079, -080): a line under the list with the sum of one number field over
  every record the list's filter matches (not only the rows shown), formatted per the reader's locale (currency or
  number), optionally rounded, and an optional weighted sum: each value times a factor read on the record or through
  a relation (an extended reference, optionally a list item on it matched by a field of the row, e.g. the stage of
  the lead's pipeline with its `probability`). Text with `{sum}` and `{weighted}`, a reader text.
- **Next step column** (`columns[].type: "next-step"`, REQ-WDG-076, -081): the earliest open record of another schema that
  points at the row through a configured relation field, as "title · date". One request for all rows shown.
- **Row link to another app** (`content.rowLink: {app, path}`, REQ-WDG-077): a row opens
  `/apps/<app><path>` with `{field}` tokens from the row; ctrl, cmd, shift or a middle click opens a new tab.
- **Header link query** (`headerLink.query`, REQ-WDG-078): the card's header link carries query parameters,
  encoded and appended to its href.
- **`conduction` template v4 and `conduction-boards` seed v4** (REQ-TMPL-026 modified): "Mijn leads" uses all four.
  The expected close date column makes room for the next step, as the board draws it.

## How
LaunchPad renders the object list through the shared `CnObjectListWidget` (ConductionNL/nextcloud-vue). This change
does not touch that library: a LaunchPad host renderer `ObjectListHost` wraps it, the way `ChartHost` and `ImageHost`
wrap theirs. The host
- maps a `next-step` column onto a host cell formatter (the library's `cnFormatters` hook) that reads from a small
  reactive cache the host fills with one request per batch of rows;
- handles the list's `row-click` / `row-aux-click` events for `rowLink`;
- reads the totals with its own request on the list's register, schema and filter (`@me` and the other tokens
  resolved by the library's `resolveFilterTokens`), and draws the footer line with the plain footer links beside it.

`WidgetWrapper` appends `headerLink.query` to the link it draws.

## Decisions
- Footer copy follows the board: "Open: {sum} · gewogen {weighted}" (with the colon the board draws).
- The weighted sum rounds to hundreds (`roundTo: 100`), as the board does: 24.290 shows as € 24.300. The open sum
  stays exact (58.700).
- The weight is the stage probability of the lead's pipeline (relation `pipeline`, list `stages`, matched on
  `name` = the lead's `stage`), not the lead's own `probability` copy, so a pipeline change moves the figure.
- The next step reads pipelinq `crmTask` on `leadId`, open is `open` or `in_progress`, earliest `deadline` first; a task
  without a deadline shows its `preferredTimeSlot` ("Deze week"), as the board's "Terugbellen · deze week".
- The pipeline slug is `uitbreidingen-bij-klanten`: pipelinq main's `conduction` example set gives the pipeline no
  slug field, so the slug of its title is used.
- The totals request caps at 200 records (`footerSum.limit`); more open records than that is a different page.

## Impact
- Frontend: new `ObjectListHost.vue`, `utils/objectListExtras.js`; `widgetRegistry.js` (renderer override and reader
  texts), `WidgetWrapper.vue` (header link query).
- Data: `data/templates/conduction.json` v4, `data/demo-seed/conduction-boards.json` v4 and its `.en.json`.
- `lib/widget-text-paths.json`: `footerSum.text` and `columns[].nextStep.emptyLabel` for object-list.
- Permissions: none new. Every request runs as the reader; records the reader may not read are not counted.
- Templates: placements without the new keys render exactly as before.
- Archive order: REQ-TMPL-026 is added by `conduction-dashboard-seed`, still open; archive that change first, then this one.
- Since 20 Dec 2026 "Mijn leads" sits on the Sales dashboard (`conduction-sales`, board `conduction/LpSales`) and no shipped board places "Pijplijn Uitbreidingen"; REQ-TMPL-026 in this change follows the shipped boards.
