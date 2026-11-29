# Design: dashboard-title-widget

## The widget

A built-in widget type `title`, registered like `header` (header-widget REQ-HDR-001) in the widget type registry and
the server-side catalogue, but marked `singleton: true` and `compulsory: true` at type level. The catalogue flag is
what the picker, the placement API, the edit menu and the repair step read; nothing special-cases the type by name
in the renderer.

Placement shape in `oc_launchpad_widget_placements`:

```json
{
  "widgetId": "title",
  "gridX": 0, "gridY": 0, "gridWidth": 12, "gridHeight": 2,
  "isCompulsory": 1,
  "content": { "type": "title", "content": { "subline": "greeting", "greeting": true, "showDate": true, "showWeek": true } }
}
```

`content.subline` is `greeting`, `description` or `none`. The three switches only matter in `greeting` mode and
default to true. The widget stores no title text: the component reads the dashboard's name and description from the
dashboard envelope (and its language variants, dashboard-language-content REQ-LANGUI-002) at render time.

Minimum size `w: 3, h: 1`. At `h: 1` the component renders the title only, one line with an ellipsis; from `h: 2`
the subline shows. The widget draws no card: like the greeting row on `LpVandaag` it sits on the page ground, the
grid item has no `.lp-card` surface. In edit mode it gets the same selection ring, drag grip and resize corner as
every widget, plus the `Vast` pill (the compulsory indicator of permissions REQ-PERM-004, relabelled for this type).

## Exactly one

- `DashboardService::create()` (every path: user create, bootstrap, template copy, fork, showcase import, demo load)
  calls `TitlePlacementService::ensure(dashboardId)`, which inserts the placement at `(0, 0, columns, 2)` when the
  dashboard has none. The showcase importer and the template installer call it after their own placements are
  written and move those down by 2 when a title is added.
- `POST /api/dashboard/{id}/widgets` with `widgetId: title` answers 409 when one exists; `DELETE` on the title
  placement answers 409 with the compulsory message (admin-templates REQ-TMPL-023); the duplicate action
  (`d-widget-twice`) refuses the type. `PlacementUpdater` ignores `isVisible`, `isCompulsory` and `widgetId` on it and
  accepts `gridX`, `gridY`, `gridWidth`, `gridHeight` and `content`.
- The widget picker (`Widget toevoegen`) does not list `title`. The personal layer (`build-personal-hide`) refuses to
  hide it; conditional visibility rules skip it.
- `PlacementReader::forViewer()` adds an in-memory title placement at `(0, 0, columns, 2)` when a dashboard has none
  (a dashboard restored from an old version snapshot, dashboard-versioning), so the renderer never draws a page
  without one; the next Save persists it.

## The page header row

`WorkspaceApp.vue` keeps the header row but drops the `h1` and the meta line from it; it holds the actions only
(More, Download, the period control), right-aligned, and collapses to the More icon button on a narrow screen. The
row is absent on the kiosk, share and embed routes, which never had More. The dashboard switcher and the draft bar
(publication-is-a-version) are unaffected.

## First paint

`FirstPaintShell` stops printing a page header and prints the title widget's frame like every other frame
(REQ-FPS-002), at its grid position, with the title as the `h1` and the subline as text, both computed server-side
as the greeting row is today (reader's language and time zone, the date, the week). The action row is printed as the
boxes of its mounted size (unchanged). The hand-over rule (REQ-FPS-003) covers the title frame like any frame.

## Narrow layout

`columnOpts.layout` on four columns or fewer (REQ-GRID-007) sorts the title placement first, then the others in
reading order. The server shell uses the same ordering for its 4-column frames.

## Repair step

`Repair\MoveTitleIntoGrid` (one run per instance, recorded in app config) for every dashboard:

1. If a placement has `content.type: header` with `content.content.ground: true`: it becomes `widgetId: title` with
   `subline: greeting` and the header's `greeting`, `showDate`, `showWeek` switches; its position and size stay.
2. Else: insert a title placement at `(0, 0, columns, 2)` with `subline: description`, and add 2 to `gridY` of every
   other placement on the dashboard (every language variant's widget tree alike).
3. Idempotent: a dashboard that already has a title placement is skipped.

The step writes no version (dashboard-versioning): the change is structural, not an edit. Template definitions
(admin-templates) get the same treatment so a resync does not remove the title (REQ-RESYNC-004 reconciles
compulsory widgets).

## Strings

Widget settings: "Titel instellen", "De titel is de naam van het dashboard, in de taal van de lezer. Je wijzigt hem
onder Dashboardinstellingen.", "Onder de titel", "Begroeting, datum en week", "Beschrijving, soort dashboard en
laatste wijziging", "Niets", "Begroeting met voornaam", "Datum", "Weeknummer". Edit menu: "Instellen" and the note
"De titel hoort bij het dashboard. Verplaatsen en vergroten kan, verwijderen en dupliceren niet." Pill: "Vast".
English as on the board's catalogue. No em-dashes, sentence case.
