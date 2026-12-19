## MODIFIED Requirements

### Requirement: A widget below the fold loads when it comes into view (REQ-WDG-044)

On a dashboard in view mode, a widget below the first screen SHALL mount its content, and so ask its source, only when its
card comes into the visible area, or once the page has settled (2.5 seconds after the card appeared, at the browser's next
idle moment), or when the page is about to print, whichever comes first. Its card (frame, title, place in the grid) SHALL
show from the start. A widget whose content has mounted SHALL stay mounted. In edit mode, in the headless export render
(`?export=1`) and in a browser without IntersectionObserver every widget's content SHALL mount at once.

#### Scenario: The case list below the fold waits for the reader

- **GIVEN** Pieter's start page has the case list widget below the fold
- **WHEN** he opens the start page
- **THEN** the widgets on screen ask their sources and the case list does not yet
- **AND** when he scrolls the case list into view it asks its source and shows the cases

#### Scenario: Everything has loaded before a download

- **GIVEN** Pieter opened his start page and did not scroll
- **WHEN** the page has settled, or he chooses Download
- **THEN** every widget has mounted, so the printed dashboard shows every widget's content

#### Scenario: Edit mode shows every widget at once

- **GIVEN** Pieter edits his start page
- **WHEN** the dashboard shows in edit mode
- **THEN** every widget's content mounts at once

### Requirement: The widgets on the first screen render in the first pass (REQ-WDG-047)

A widget whose top row starts within the first screen of the workspace SHALL mount in the dashboard's first render,
without waiting for it to be reported in view. As soon as the dashboard's placements are known, the renderer of every
widget type within the first screen or one viewport height below it SHALL start loading. Widgets further down than the
first screen SHALL mount their content when they come into view (REQ-WDG-044), so their source reads are not part of
the page's load.

#### Scenario: The first screen renders at once
@e2e exclude a timing property (no observer round, chunk requested early); pinned by src/utils/__tests__/firstViewport.spec.js and src/components/__tests__/WidgetWrapper.spec.js ('mounts a widget on the first screen at once and leaves one further down to the observer'); measured in the PR on the reference stack

- **GIVEN** Pieter's start page has tiles in its top rows and a chart far below
- **WHEN** he opens the start page
- **THEN** the tiles render in the first pass, with their renderer requested as soon as the dashboard is known
- **AND** the chart shows a loading state until it comes into view

#### Scenario: A widget just below the first screen waits for the reader
@e2e exclude a timing property (no source read during the page load); pinned by src/components/__tests__/WidgetWrapper.spec.js ('leaves a widget one screen below to the observer, which mounts it only when it is in view'); measured by the Workspace budget in the PR's CI dispatch

- **GIVEN** Marieke's team board has a calendar widget starting less than one screen height below the first screen
- **WHEN** she opens the board
- **THEN** the calendar's renderer is requested with the first screen, but the widget does not ask its source yet
- **AND** when she scrolls it into view, or the page has settled, it asks its source and shows the events

#### Scenario: A calendar on the first screen does not wait for its own round trip
@e2e exclude a timing property (one request fewer during the page load); pinned by tests/Unit/Controller/WorkspaceApiReadsTest.php ('testTheEventsOfFirstScreenCalendarWidgetsAreCarried', 'testTheCalendarWindowIsWrittenAsTheBrowserWritesIt'); measured by the Workspace budget in the PR's CI dispatch

- **GIVEN** Pieter's start page has an agenda calendar widget in its top rows, and his stored time zone is the browser's
- **WHEN** he opens the start page
- **THEN** the page carries that widget's events for the window the widget asks (today 00:00 to the end of today plus its days ahead, written as UTC ISO strings), so the widget shows them without asking the server
- **AND** a hidden calendar, a month or week view, or one below the first screen is not carried and asks as before
