# Delta: first-paint-shell

## ADDED Requirements

### Requirement: REQ-FPS-011 The shell draws the loaded page's ground and card shape

The first-paint shell SHALL draw its region on the same page ground the mounted app root draws
(`--nldesign-component-content-surface-background-color`, falling back to `--color-background-hover`), and its cards
with the corner radius `--lp-first-paint-card-radius` (default `12px`) and the top border `--lp-first-paint-card-accent`
(default the card's own 1px frame), so a house style that squares its cards or gives them a top line can make the
loading page look like the loaded page. Without these options the shell looks as before. The shell's region SHALL
also carry the class the mounted app's content region carries (`app-content`), so a house style that repaints the
content region (for example thematiq's design systems, which paint it `--color-main-background` and leave a set
without a content surface white) repaints the shell the same way.

#### Scenario: A house style with square cards and a top line

- **GIVEN** a house style that sets `--lp-first-paint-card-radius: 0px` and `--lp-first-paint-card-accent: 4px solid <highlight>`
- **WHEN** a start page loads and the shell shows "Widgets worden geladen"
- **THEN** the shell's cards MUST be square with the 4px line along the top, on the style's content surface

#### Scenario: A house style that sets nothing

- **GIVEN** a house style that names neither option nor a content surface
- **WHEN** the shell shows
- **THEN** its cards MUST keep 12px corners and the 1px frame, on `--color-background-hover`

#### Scenario: A house style that repaints the content region

- **GIVEN** a house style whose design system paints the app's content region (`.app-content`) itself, and that names no content surface (rijkshuisstijl: white)
- **WHEN** a start page loads and the shell shows
- **THEN** the shell's region MUST carry `app-content` and draw the same ground as the loaded page's `#app-content-vue`, so the page does not change colour at hand-over

@e2e exclude pinned by Vitest firstPaintShellGround.spec (the shell's ground equals CnAppRoot's page ground; option defaults)
