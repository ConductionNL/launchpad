# Delta for widgets

## ADDED Requirements

### Requirement: A widget can report its own card link (REQ-WDG-060)
A widget MAY report `link` (`{ label, href }`) in its `header` payload. The card MUST show it as its foot link when
the placement sets no `content.headerLink`; a placement's own link MUST win. A later payload without `link` MUST clear
a reported one.

#### Scenario: A reported link at the card foot
- GIVEN a placement without `headerLink` whose widget reports a link
- WHEN the card renders
- THEN the link sits at the card foot under a rule

#### Scenario: The placement link wins
- GIVEN a placement with its own `headerLink`
- WHEN its widget reports a different link
- THEN the card keeps the placement's link
