---
kind: spec
depends_on: []
chain: []
---

# Proposal: dashboard-title-widget

## Why

Ruben's review of 29 November 2026, launchpad item 70, on board `LpDemoDrilldown`: stat cards beside the title row
are a good concept. Today the dashboard title and its subline live in the page header above the grid
(first-paint-shell REQ-FPS-001, dashboards REQ-DPD-001), so nothing can stand beside them and the first grid row
starts under an empty right half. The greeting row of the start page is already a header placement that draws itself
on the page ground (`content.ground: true`), which is the title widget in all but name.

Ruben: the dashboard title becomes a compulsory widget (title plus subline: greeting, date and week, or the
description) that can be moved and resized but never removed, so other widgets can sit beside it in the same row.
The More button stays a page control. Every dashboard gets one; a repair step places it at the top at full width on
existing dashboards, with no visual change until someone moves it. Kiosk, public share, embed and the first paint
render it the same.

Boards are canon. Design-system board `launchpad/LpTitelWidget` draws the widget in edit mode (handles, the Vast
pill, a menu with Instellen only), the Titel instellen window, the dashboard with counters beside the title and only
More above the grid, and the narrow layout with the title first.

## What changes

- **dashboard-title-widget** (new capability): the widget type `title`, exactly one per dashboard, created with the
  dashboard, never removed, duplicated or hidden, moved and resized like any widget, its subline modes, the Titel
  instellen window, the narrow layout, the repair step, and the same render on every route.
- **first-paint-shell**: REQ-FPS-001 renders the title widget as text at its grid position instead of a page header
  with a title; the header placement with `content.ground: true` is gone.
- **runtime-shell**: REQ-SHELL-NOBQ becomes the rule for the whole page header row: launchpad's own actions only
  (More, Download, the period control), no title.
- **dashboards**: REQ-DPD-001's line (kind, rights, default marker, last changed) is the title widget's subline in
  description mode.
- **dashboard-kiosk-mode**: REQ-KIOSK-001 names the title widget where it named "the dashboard's own page header".

## Decisions taken in this change (for Ruben to confirm or flip)

1. **The widget has no title text of its own.** It shows the dashboard's name in the reader's language
   (dashboard-language-content). Renaming happens in Dashboard settings, as today; the Titel instellen window says
   so. No second place where the name can drift.
2. **Three subline modes.** `greeting` (greeting with first name, date, week number, each switchable, the rules of
   lpvandaag-start-page), `description` (the dashboard's description when it has one, then the REQ-DPD-001 line:
   kind of dashboard, what the reader may do, "opent als eerste", last changed), or `none`. The repair step picks
   `greeting` for a dashboard whose header placement had `content.ground: true` (it already drew the greeting) and
   `description` for every other dashboard, so the page reads as before.
3. **The More button, Download and the period control stay above the grid**, right-aligned in a slim action row
   with no title. On a narrow screen the row keeps the More icon button. Kiosk, share and embed have no action row
   (they have no More), so there the grid starts at the top.
4. **One column puts the title first.** On a grid of four columns or fewer (REQ-GRID-007) the title widget is the
   first item whatever its x and y on the wide grid, then the rest in reading order.
5. **The title widget's edit menu has Instellen only.** No Dupliceren, no Verwijderen, no Insluittoken maken: a
   title on its own says nothing to embed. Hide for me (build-personal-hide), conditional visibility and `isVisible`
   do not apply to it.
6. **The welcome banner keeps its own greeting switches.** A header with `banner: true` (default-widget-bundle
   REQ-DWB-008) and the title widget are independent; the repair step gives the start page a title widget in
   `description` mode, so nothing is said twice unless an owner switches the greeting on in both.
7. **Minimum size 3 by 1.** At one row the subline is dropped and the title is one line with an ellipsis; at two rows
   and more both lines show. Default on repair: x 0, y 0, the dashboard's column count wide, 2 high; everything else
   moves down by 2.
8. **The page's `h1` is the widget's title**, on every route, so there is exactly one `h1` and it is where the title
   is.
