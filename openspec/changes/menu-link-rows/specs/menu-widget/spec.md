## ADDED Requirements

### Requirement: REQ-MENU-014 A menu placement can draw its links as rows
A menu placement with `content.linkRows: true` MUST draw each link as a row of at least 34px with a chevron at its end,
on the card's 18px inset, its groups as captions. A placement without the option, or with any other value, MUST keep
the flat link list.

#### Scenario: The department page's guide
- GIVEN a menu placement in tree style, opened fully, with `content.linkRows: true`
- WHEN the dashboard renders
- THEN each link is a row of at least 34px with a chevron at its end
- AND the first link's text starts 8px inside the card's 18px inset

#### Scenario: The organisation menu keeps its look
- GIVEN a menu placement without `linkRows`
- WHEN the dashboard renders
- THEN the placement is not marked `launchpad-widget--menu-link-rows`
