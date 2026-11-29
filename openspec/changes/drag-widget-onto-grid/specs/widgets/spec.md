# Delta: widgets

## ADDED Requirements

### Requirement: A widget can be dragged from Add widget onto the grid (REQ-WDG-051)

In edit mode, each card in the Add widget window (board `launchpad/LpWidgetKiezen`) MUST be draggable onto the
dashboard grid (board `launchpad/LpWidgetSlepen`):

- When the drag starts, the window MUST collapse to a slim tray at the bottom of the page: the kicker, the title
  "Add widget, collapsed while dragging" (nl "Widget toevoegen, ingeklapt tijdens het slepen"), one row of cards with
  the dragged card's place drawn as a dashed outline, and the actions Add at…, Open window and Close. The tray's hint
  MUST read "Drag a card onto the dashboard. The window comes back when you drop or press Esc." (nl "Sleep een kaart
  naar het dashboard. Het venster komt terug als je loslaat of Esc drukt.").
- While the pointer is over the grid, a dashed outline MUST mark the cells the widget would take, at the widget
  type's default size, with "<widget> goes here" (nl "<widget> komt hier") and the line "Column <c>, row <r> · <w>
  wide, <h> high · nothing shifts" (nl "Kolom <c>, rij <r> · <w> breed, <h> hoog · niets schuift"). Where those cells
  are taken, the last part MUST read "widgets below move down" (nl "widgets eronder schuiven omlaag") and the grid
  MUST make room the way it does when a widget is moved in edit mode (grid-layout). The dashboard MUST NOT move while
  the outline is over free cells.
- Dropping MUST add the widget to the edit draft (dashboards REQ-EDIT-001) at the outlined cells, and the window MUST
  come back. Escape, or a drop outside the grid, MUST cancel the drag, add nothing, and bring the window back.
- A widget type with a set-up form (REQ-WDG-010) MUST open that form after the drop; Cancel in the form MUST remove
  the dropped widget from the draft.

The dropped widget is a draft change: Save stores it (REQ-EDIT-002), Cancel discards it (REQ-EDIT-004). A click on a
card keeps adding it at the first free spot.

**Why.** Ruben's review of 29 Nov 2026, launchpad item 36; board LpWidgetSlepen (design-system#1227).

#### Scenario: Dragging Calendar to a free spot

- **GIVEN** Femke edits Mijn werkplek with Add widget open, and column 7, row 3 is free for 4 by 3 cells
- **WHEN** she drags the Calendar card over column 7, row 3
- **THEN** the window MUST have collapsed to the tray, the Calendar slot in the tray MUST be a dashed outline
- **AND** the grid MUST show the outline of 4 by 3 cells with "Calendar goes here" and "Column 7, row 3 · 4 wide,
  3 high · nothing shifts", and no widget MUST have moved

#### Scenario: The drop lands in the draft

- **GIVEN** Femke is dragging the Calendar card over column 7, row 3
- **WHEN** she drops it
- **THEN** the draft MUST hold a Calendar placement at column 7, row 3, 4 wide and 3 high, and the window MUST be back
- **AND** nothing MUST be stored until she chooses Save

#### Scenario: Escape cancels the drag

- **GIVEN** Femke is dragging a card over the grid
- **WHEN** she presses Escape
- **THEN** no widget MUST be added and the window MUST be back

### Requirement: Add at… places a widget without a mouse (REQ-WDG-052)

Enter on a focused card in Add widget, or Add at… in the tray, MUST open the menu "Add <widget> at" (nl "<widget>
toevoegen op") with, in this order:

1. "First free spot: column <c>, row <r>" (nl "Eerste vrije plek: kolom <c>, rij <r>")
2. "Top, the dashboard shifts down" (nl "Bovenaan, het dashboard schuift omlaag")
3. "Bottom, after <last widget>" (nl "Onderaan, na <laatste widget>")
4. "Choose column and row…" (nl "Kolom en rij kiezen…"): the drop outline of REQ-WDG-051 appears on the grid and moves
   with the arrow keys, Enter places, Escape goes back to the card, with the hint "Arrow keys choose, Enter places, Esc
   goes back to the card." (nl "Pijltjes kiezen, Enter plaatst, Esc terug naar de kaart.").

Each choice MUST put the widget where a drag to that spot would, into the draft, with the same set-up rule as
REQ-WDG-051. The menu is a WAI-ARIA menu; the computed spots MUST be in the item labels, so a screen reader reads
them.

#### Scenario: First free spot by keyboard

- **GIVEN** Femke tabs to the Calendar card in Add widget, and the first free spot for 4 by 3 is column 7, row 3
- **WHEN** she presses Enter
- **THEN** the menu "Add Calendar at" MUST open with "First free spot: column 7, row 3" first
- **AND** choosing it MUST add Calendar to the draft at column 7, row 3

#### Scenario: Choosing column and row

- **GIVEN** Femke chose "Choose column and row…" for Calendar
- **WHEN** she presses the right arrow twice and Enter
- **THEN** Calendar MUST be added to the draft two columns to the right of where the outline started
