## ADDED Requirements

### Requirement: REQ-WDG-070 A section heading can carry a link and leave out its rule

A section heading placement with `content.link` holding a non-empty `label` and `href` SHALL draw that link at the
heading's right. With `content.showRule` `false` it SHALL NOT draw the rule under the heading. Its title and link
colours SHALL follow `--cn-widget-section-heading-color` and `--cn-widget-section-heading-link-color` when set. A
placement without these SHALL render as before.

#### Scenario: Heading with a link and no rule

- **GIVEN** a section heading "Snel naar" with link "Snelkoppelingen aanpassen" and `showRule` `false`
- **WHEN** the page renders
- **THEN** the link shows at the heading's right and no line shows under the heading

#### Scenario: Default unchanged

- **GIVEN** a section heading with only a title and a description
- **WHEN** the page renders
- **THEN** it shows the title, the description and the rule, in the main text colour, as before
