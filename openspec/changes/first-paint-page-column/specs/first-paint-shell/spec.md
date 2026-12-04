## ADDED Requirements

### Requirement: REQ-FPS-012 The shell keeps the loaded page's column

The first-paint shell SHALL read two CSS options a house style may set, so a style that holds the loaded page in a
narrower column or spaces its cards differently can make the loading page sit where the loaded page sits:
`--lp-first-paint-column-width` (default the full width) centres the shell's region in a column of that width with
launchpad's 20px side inset inside it, and `--lp-first-paint-item-margin` (default `8px`) is the space every frame
keeps around its card. Without these options the shell looks as before.

#### Scenario: A house style with a 1280px column and 10px between cards

- **GIVEN** a house style that sets `--lp-first-paint-column-width: 1280px` and `--lp-first-paint-item-margin: 10px`, and holds the loaded page in the same column
- **WHEN** a start page loads at 1440px and the shell shows "Loading widgets"
- **THEN** every frame MUST sit where the grid puts its widget, within 1 px, and the title MUST not move at hand-over

#### Scenario: A house style that sets neither

- **GIVEN** a house style that names neither option
- **WHEN** the shell shows
- **THEN** its region MUST run the full width with the 20px inset and its frames MUST keep 8px around their cards

@e2e exclude pinned by Vitest firstPaintPageColumn.spec (the options and their defaults); the geometry is first-paint-shell.spec.ts 'every frame sits where the grid puts its widget'
