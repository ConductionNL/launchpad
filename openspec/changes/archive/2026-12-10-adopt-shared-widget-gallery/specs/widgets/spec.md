# widgets Delta: adopt-shared-widget-gallery

**Status**: draft
**Scope**: launchpad's Add widget window runs on nextcloud-vue's `CnWidgetPicker`, `CnWidgetDropOutline` and `CnWidgetMiniature` (nextcloud-vue change `shared-widget-gallery`). Decision Ruben 7 Dec 2026.

## ADDED Requirements

### Requirement: Add widget is the shared widget picker (REQ-WDG-071)

Launchpad's Add widget window SHALL be nextcloud-vue's `CnWidgetPicker`, its drop outline `CnWidgetDropOutline` and its miniatures `CnWidgetMiniature`. Launchpad SHALL NOT keep its own copy of these components. Launchpad's stores SHALL supply the catalogue as cards, with launchpad's kinds (All, Content, Tiles and links, Layout, People, Data and charts, From other apps, Office) and its sections ("Widgets from Launchpad", "From other Nextcloud apps"). A click SHALL select a card, and Add widget or a double click SHALL place it at the first free spot, as the shared picker does for every host (nextcloud-vue REQ-SWG-004). Placing SHALL stay launchpad's: a card the picker hands back with `add` SHALL be placed in the edit draft (REQ-EDIT-001) as before, and nothing SHALL be stored until Save.

#### Scenario: The window is the shared component
- **GIVEN** Pieter edits My workspace
- **WHEN** he chooses Add widget
- **THEN** the dialog in the document is `CnWidgetPicker` with the kicker "My workspace"
- **AND** launchpad's source holds no `WidgetPickerModal`, `DropOutline` or `WidgetMiniature` component

#### Scenario: A click and Add widget place at the first free spot
- **GIVEN** Pieter edits My workspace with Add widget open, and the first free spot for 4 by 3 is column 7, row 3
- **WHEN** he clicks the Calendar card and chooses Add widget
- **THEN** the draft holds a Calendar placement at column 7, row 3, and nothing is stored until he saves

### Requirement: Launchpad's own parts of the window enter through slots (REQ-WDG-072)

The assistant line (REQ-WDG-045) SHALL be launchpad's content in the picker's `#before-search` slot. The App or link tile form (REQ-WDG-040) SHALL be launchpad's `TileEditor` in the `#card-form` slot, opened by the App or link tile card. "Can't find your app?" SHALL be launchpad's content in the `#after-sections` slot. Each SHALL behave as its requirement says today.

#### Scenario: The assistant line still proposes a card
- **GIVEN** the server has a text-to-text assistant
- **AND** Pieter opens Add widget on My workspace
- **WHEN** he describes "where I handle my cases" and asks
- **THEN** the line above the search proposes the app tile Case system with one sentence why
- **AND** Place it like this places a one-cell tile for Case system in the draft

#### Scenario: The tile form opens inside the window
- **GIVEN** Add widget is open on Tiles and links
- **WHEN** Pieter chooses App or link tile
- **THEN** the tile form shows inside the window under "Tiles and links / App or link tile"
- **AND** its back button shows the cards again

### Requirement: Every Add widget behaviour survives the move (REQ-WDG-073)

After the move, REQ-WDG-010, REQ-WDG-028, REQ-WDG-040, REQ-WDG-041, REQ-WDG-043, REQ-WDG-045, REQ-WDG-048, REQ-WDG-049, REQ-WDG-051 and REQ-WDG-052 SHALL hold unchanged. The Playwright journeys that cover them (`widgets-picker.spec.ts`, `widgets-picker-board-sync.spec.ts`, `widgets-picker-assistant.spec.ts`, `widget-picker-miniatures.spec.ts`, `drag-widget-onto-grid.spec.ts`, `add-widget-modal.spec.ts`, `more-menu-add-widget.spec.ts`) SHALL pass without a change to what they assert.

#### Scenario: Dragging Calendar still lands in the draft
- **GIVEN** Femke edits Mijn werkplek with Add widget open, and column 7, row 3 is free for 4 by 3 cells
- **WHEN** she drags the Calendar card over column 7, row 3 and drops it
- **THEN** the window had collapsed to the tray during the drag, and the grid showed "Calendar goes here"
- **AND** the draft holds Calendar at column 7, row 3, 4 wide and 3 high, and the window is back

#### Scenario: A role still cannot add what it may not
- **GIVEN** the role Employee may not add Embedded page
- **WHEN** an employee opens Add widget
- **THEN** the Embedded page card is grey, says "Not allowed for your role" and cannot be chosen or dragged

#### Scenario: Add at… by keyboard still works
- **GIVEN** Femke tabs to the Calendar card, and the first free spot for 4 by 3 is column 7, row 3
- **WHEN** she presses Enter and chooses the first item
- **THEN** the menu read "Add Calendar at" with "First free spot: column 7, row 3" first
- **AND** the draft holds Calendar at column 7, row 3
