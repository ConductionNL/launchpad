---
kind: spec
depends_on: []
chain: []
---

# Proposal: drag-widget-onto-grid

## Why

Ruben's review of 29 November 2026, launchpad item 36: adding a widget always lands it at the next free position, and
the person then drags it to where they wanted it. They should be able to drag a card from the Add widget window
straight onto the grid, at the spot under the pointer, and do the same without a mouse.

Board `launchpad/LpWidgetSlepen` (design-system#1227) draws it: My workspace in edit mode while the Calendar card is
dragged out of Add widget. The window has collapsed to a slim tray at the bottom (kicker, title, one row of cards with
the dragged card's slot as a dashed outline, Add at…, Open window, Close). On the dashboard a dashed outline marks the
4 by 3 cells under the pointer with "Calendar goes here" and "Column 7, row 3 · 4 wide, 3 high · nothing shifts".
Without a mouse, Enter on a card opens "Add at…" with First free spot, Top, Bottom and Choose column and row. Boards
are canon, so the spec follows the board.

## What changes

All in `widgets` (the Add widget window, board LpWidgetKiezen):

- **REQ-WDG-051 (added)**: dragging a card out of Add widget collapses the window to the tray, shows the drop outline
  at the widget's default size under the pointer, and drops the widget there into the edit draft (REQ-EDIT-001); the
  window comes back on drop or Escape.
- **REQ-WDG-052 (added)**: "Add at…" on a card (Enter, or the tray's Add at…) offers First free spot, Top, Bottom and
  Choose column and row; the widget lands where a drag would put it.

A dropped or placed widget is a draft change like any other: it is stored with Save (REQ-EDIT-002) and dropped with
Cancel (REQ-EDIT-004). A widget that needs set-up (a Launchpad type with a configuration form, REQ-WDG-010) opens its
set-up window after the drop, at the spot it was dropped on.

REQ-WDG-010 is not modified here, because `widget-config-dialog-board` already carries a MODIFIED copy of it. Its
scenario "Widget selection creates placement" (auto-place at the next free position) stays true for a click on a card
and for First free spot.

## Not on the board

- The line under the outline when the cells are taken. The board draws a free spot ("nothing shifts"). This change
  specifies "widgets below move down" / "widgets eronder schuiven omlaag", which follows the grid's own move rule
  (grid-layout). The board can add that state later; if it draws a different text, the board wins.

## Out of scope

- Dragging between dashboards, or out of a well or tabs widget into the grid.
- Touch drag on phones: below the grid's single-column breakpoint the card keeps click-to-add and Add at….

## Boards

LpWidgetSlepen (new), LpWidgetKiezen (the open window, reference), LpWerkplek, LpBewerken.
