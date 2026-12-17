# Delta: widgets

## MODIFIED Requirements

### Requirement: The widgets on the first screen render in the first pass (REQ-WDG-047)

A widget whose top row starts within the first screen of the workspace, or within one viewport height below it (the
reach in which REQ-WDG-044 mounts a widget as soon as it is reported), SHALL mount in the dashboard's first render,
without waiting for it to be reported in view. As soon as the dashboard's placements are known, the renderer of every
widget type within that reach SHALL start loading. Widgets further down SHALL keep loading when they come into view
(REQ-WDG-044).

#### Scenario: The first screen renders at once
@e2e exclude a timing property (no observer round, chunk requested early); pinned by src/utils/__tests__/firstViewport.spec.js and src/components/__tests__/WidgetWrapper.spec.js ('mounts a widget on the first screen at once and leaves one further down to the observer'); measured in the PR on the reference stack

- **GIVEN** Pieter's start page has tiles in its top rows and a chart far below
- **WHEN** he opens the start page
- **THEN** the tiles render in the first pass, with their renderer requested as soon as the dashboard is known
- **AND** the chart shows a loading state until it comes into view

#### Scenario: A widget just below the first screen reads with the first screen
@e2e exclude a timing property (no observer round before the source read); pinned by src/utils/__tests__/firstViewport.spec.js ('is true for a placement whose top row starts within two screen heights') and src/components/__tests__/WidgetWrapper.spec.js ('mounts a widget one screen below at once, where the observer would mount it on its first report'); measured in the PR on the reference stack

- **GIVEN** Marieke's team board has a calendar widget starting less than one screen height below the first screen
- **WHEN** she opens the board
- **THEN** the calendar widget mounts in the first render and asks its source with the widgets on the first screen
