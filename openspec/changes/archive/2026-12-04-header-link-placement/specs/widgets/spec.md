## ADDED Requirements

### Requirement: REQ-WDG-054 A widget's link sits where its placement says

A placement's `content.headerLink` (`{ label, href, placement? }`) SHALL render at the foot of the card when
`placement` is missing or unknown, right of the title when it is `header`, and under the title when it is `title`.

#### Scenario: A link in the header

- **GIVEN** a placement with `content.headerLink` `{ "label": "Werkvoorraad", "href": "/index.php/apps/dossiq/", "placement": "header" }`
- **WHEN** the dashboard renders it
- **THEN** "Werkvoorraad" shows in the card header, right of the title, and not in the footer

#### Scenario: An existing link keeps its place

- **GIVEN** a placement with `content.headerLink` `{ "label": "Open agenda", "href": "/index.php/apps/calendar/" }`
- **WHEN** the dashboard renders it
- **THEN** "Open agenda" shows at the foot of the card, as before
