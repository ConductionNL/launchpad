# wiki-widget Specification

## Purpose
The organisation's wiki on a dashboard: search, the person's favourite pages and the recent pages.

## Requirements

### Requirement: The wiki widget shows favourites, recent pages and search (REQ-WIKI-001)

The `wiki-pages` widget SHALL read pages through OpenRegister's XWiki integration, never with credentials in the
browser. It SHALL show a search field, the person's favourites and the recent pages, at most `limit` each (default
3). Each page SHALL be a link into the wiki that opens in a new tab, with its space as detail. A page address that is
not http(s) SHALL NOT become a link. Typing SHALL search the wiki once typing pauses; a cleared search SHALL show the
favourites and recent pages again. When OpenRegister answers that no XWiki source is set up, the widget SHALL say the
wiki is not connected and ask the person to contact their administrator.

#### Scenario: Pieter's wiki

- **GIVEN** the wiki holds "Werkinstructie kapvergunningen", "Termijnen Omgevingswet" and "Legesverordening 2026"
- **WHEN** Pieter opens a dashboard with the Wiki widget
- **THEN** he sees his favourites and the recent pages as links into the wiki
- **AND** searching "leges" shows "Legesverordening 2026"

#### Scenario: The wiki is not connected

- **GIVEN** no `xwiki` source is set up in the connector app
- **WHEN** a person opens a dashboard with the Wiki widget
- **THEN** the widget says "The wiki is not connected yet. Ask your administrator to connect XWiki."

### Requirement: A person keeps favourite pages (REQ-WIKI-002)

A star on every page SHALL add it to or remove it from the person's favourites. A new favourite SHALL come first. The
favourites SHALL be kept in the person's launchpad preference `wiki-favourites`, at most 20, so they follow the person
across dashboards and devices. When saving fails, the favourites SHALL stay as they were.

#### Scenario: Starring a page

- **WHEN** Pieter stars "Termijnen Omgevingswet" and reloads the page
- **THEN** "Termijnen Omgevingswet" is the first of his favourites

### Requirement: A team wiki shows one space (REQ-WIKI-003)

With `space` set, the widget SHALL show only the pages of that space, in favourites, recent pages and search results.
The form SHALL offer the space and the number of pages per list, 1 to 20.

#### Scenario: Wiki of the team

- **GIVEN** a Wiki widget with space "Vergunningen" on the department page
- **THEN** only pages of the space "Vergunningen" show

### Requirement: The picker offers the wiki only where it can work (REQ-WIKI-004)

The picker SHALL offer the Wiki widget only when OpenRegister is enabled for the viewer, as the initial state's
`integrationApps` says. Outside edit mode a placed Wiki widget SHALL be left out for a viewer without OpenRegister; in
edit mode it SHALL render and explain that OpenRegister is needed.

#### Scenario: No OpenRegister

- **GIVEN** an instance where OpenRegister is disabled for the person
- **WHEN** they open the widget picker
- **THEN** "Wiki" is not offered

@e2e exclude covered by src/constants/__tests__/widgetRegistry.spec.js 'offers a type without an app always, and a type with one only when it is enabled for the viewer' (vitest)

### Requirement: A placement can draw the wiki lists compact (REQ-WIKI-005)
A `wiki-pages` placement MAY set `content.layout: 'compact'`. The widget MUST then draw the favourites as links with a
star before each and no toggle button, and the recent pages and search results as one-line rows with the title first and
the detail at the end. A placement MAY set `content.recentTitle`; the recent list's heading MUST then read that text.
Without these options the widget MUST keep the status list with star buttons under "Recent".

#### Scenario: Compact lists
- GIVEN a placement with `layout: 'compact'` and `recentTitle: 'Recently viewed'`
- WHEN the widget shows two favourites and one recent page with the detail "gisteren"
- THEN the favourites are two starred links without buttons
- AND the recent page is one row ending in "gisteren" under "Recently viewed"

#### Scenario: Default unchanged
- GIVEN a placement without a layout
- WHEN the widget loads
- THEN it shows the status list under "Recent"

### Requirement: A placement can show pages while no wiki is connected (REQ-WIKI-004)
A `wiki-pages` placement MAY set `content.pagesWhenNotConnected` (`{ favourites, recent }`, each a list of
`{ title, url?, meta? }`). While OpenRegister answers that no wiki is connected, the widget MUST show the search field
and these pages as its favourites and recent lists instead of the "not connected" line. When the option is unset or
holds no page with a title, the widget MUST keep the "not connected" line. A connected wiki MUST always show its own
pages.

#### Scenario: Example pages stand in for a missing wiki
- GIVEN no wiki is connected
- AND the placement sets two favourites and one recent page
- WHEN the widget loads
- THEN it shows the search field, the two favourites and the recent page with its meta as detail
- AND it does not show the "not connected" line

#### Scenario: A connected wiki wins
- GIVEN a connected wiki with favourites
- AND the placement sets example pages
- WHEN the widget loads
- THEN it shows the wiki's own favourites

#### Scenario: An empty set keeps the line
- GIVEN no wiki is connected
- AND the placement's example pages have no titles
- WHEN the widget loads
- THEN it shows "The wiki is not connected yet"

### Requirement: The compact layout draws a compact search field (REQ-WIKI-006)
With `content.layout: 'compact'` the `wiki-pages` widget MUST draw its search field as a search input with a magnifier
before the placeholder "Search the wiki" and a label that is visually hidden but read by assistive technology. Typing
in it MUST search the wiki as the default field does. Without the layout option the widget MUST keep the labelled text
field.

#### Scenario: Compact search field
- GIVEN a placement with `layout: 'compact'`
- WHEN the widget loads
- THEN the search field shows a magnifier and the placeholder "Search the wiki"
- AND its label "Search the wiki" is linked to the field and visually hidden
- AND typing "leges" searches the wiki for "leges"

#### Scenario: Default unchanged (compact layout draws a compact search field)
- GIVEN a placement without a layout
- WHEN the widget loads
- THEN the search field is the labelled text field
