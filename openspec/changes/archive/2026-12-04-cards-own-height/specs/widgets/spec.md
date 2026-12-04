## ADDED Requirements

### Requirement: A card can keep the height of its content

A placement whose `content.sizeToContent` is `true` SHALL, outside edit mode, take the height of its content instead
of its authored grid rows. A placement without it SHALL keep its authored rows.

#### Scenario: A short list keeps its own height

- **GIVEN** a placement six rows high with `content.sizeToContent` true whose list is three rows long
- **WHEN** the dashboard renders it in view mode
- **THEN** the card ends below its last row instead of at its sixth grid row

#### Scenario: Editing keeps the authored rows

- **GIVEN** the same placement
- **WHEN** the dashboard is in edit mode
- **THEN** the card takes its authored six rows

### Requirement: A card head can show its texts as written

A placement whose `content.headerTextAsWritten` is `true` SHALL show its title, subtitle and header link as written,
without the app's translation catalogue. A placement without it SHALL be translated as before.

#### Scenario: The title Mail stays Mail

- **GIVEN** a placement titled "Mail" with `content.headerTextAsWritten` true and a Dutch reader
- **WHEN** the dashboard renders it
- **THEN** the card title reads "Mail", not "E-mail"
