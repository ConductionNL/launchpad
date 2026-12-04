## ADDED Requirements

### Requirement: REQ-TTL-015 A title can hide the page's controls

A title placement with `content.showControls` `false` SHALL NOT show the page's controls (More, the status line, the
period control) while the page is read, and SHALL NOT move them to another row or let them float. A placement without
it, or with `true`, SHALL show them at the title's top right as before. Edit mode SHALL keep its controls in the edit
bar.

#### Scenario: Band without More

- **GIVEN** a role start page whose title placement sets `showControls` `false`
- **WHEN** the reader opens the page
- **THEN** no "Meer" button shows in the greeting band, nor above or beside it

#### Scenario: Default unchanged

- **GIVEN** a title placement without `showControls`
- **WHEN** the page renders
- **THEN** More shows at the title's top right, as before
