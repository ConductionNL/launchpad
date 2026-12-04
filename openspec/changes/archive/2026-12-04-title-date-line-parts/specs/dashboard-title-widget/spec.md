## ADDED Requirements

### Requirement: REQ-TTL-013 The date line above a greeting heading can name who the page is for and the week

The `title` widget with the greeting as its heading SHALL write, when the date is on, the text of
`dateLineContext` and, with `dateLineWeek` true, the ISO week after the date, joined by " · ".
Without them the date line SHALL be the date alone.

#### Scenario: A team lead's date line
- **GIVEN** a title with `heading` "greeting", `dateLineContext` "team registratie Utrecht" and `dateLineWeek` true
- **WHEN** a Dutch reader opens the page on Monday 30 November 2026
- **THEN** the line above the greeting reads "maandag 30 november 2026 · team registratie Utrecht · week 49"

#### Scenario: Nothing asked
- **GIVEN** a title with `heading` "greeting" and neither key
- **WHEN** the page renders
- **THEN** the line above the greeting is the date alone

#### Scenario: The date is off
- **GIVEN** a title with `showDate` false and both keys set
- **WHEN** the page renders
- **THEN** no date line is drawn

### Requirement: REQ-TTL-014 A figure's second line shows in the reader's language

The `title` widget SHALL resolve each figure's `note` and its `dateLineContext` in the reader's language.

#### Scenario: Both sides list the same texts
- **GIVEN** `lib/widget-text-paths.json` lists the `title` paths
- **WHEN** the frontend registry is loaded
- **THEN** the `title` entry declares the same translatable paths
