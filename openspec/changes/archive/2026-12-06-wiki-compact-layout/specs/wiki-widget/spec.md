# Delta for wiki-widget

## ADDED Requirements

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
