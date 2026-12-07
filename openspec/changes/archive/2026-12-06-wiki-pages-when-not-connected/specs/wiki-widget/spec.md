# Delta for wiki-widget

## ADDED Requirements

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
