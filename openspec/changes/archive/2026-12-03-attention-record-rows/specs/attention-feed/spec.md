## ADDED Requirements

### Requirement: REQ-ATT-WIDGET-ONLY-001 An attention widget can list only its own sources
An attention widget with `content.appSources: false` SHALL count only the sources in `content.sources`; the apps'
declared sources and invalid declarations SHALL be left out, not reported as failed. Without the option both count.

#### Scenario: own sources only
- GIVEN a placement with `appSources: false` and one source of its own
- WHEN Dossiq declares "Cases past their deadline"
- THEN the widget shows only its own source's rows and names no failed app

### Requirement: REQ-ATT-RECORD-TITLE-001 A source can name each record's row
A source with `recordTitle` SHALL name each record's row with that template filled from the record (`{path}` tokens as
in `recordReason`); a record that fills no token SHALL keep its `title`, `name` or id.

#### Scenario: an appointment named by place and subject
- GIVEN `recordTitle: "Afspraak {location}: {subject}"`
- WHEN the record has location "Balie 2" and subject "Inschrijving eenmanszaak"
- THEN the row reads "Afspraak Balie 2: Inschrijving eenmanszaak"

### Requirement: REQ-ATT-WHEN-SOURCE-001 A source can name the date of its "when" column
A source with `whenField` SHALL have its rows' "when" column read that field instead of the widget's
`content.whenField`. With `whenPrecision: "day"` a date today SHALL read "today" even when it has a time.

#### Scenario: a callback due today at 17:00
- GIVEN a source with `whenField: "slaDeadline"` and `whenPrecision: "day"`
- WHEN a record's slaDeadline is today 17:00
- THEN its "when" column reads "today"

### Requirement: REQ-ATT-ORDER-WHEN-001 An attention list can be in time order
With `content.order: "when"` the rows SHALL be ordered by their "when" date, earliest first, and rows without one SHALL
follow in their ranked order. Without it the ranked order stays.

#### Scenario: appointment before a termijn
- GIVEN rows dated today 11:00 and 3 December, and one undated row
- THEN they read 11:00, 3 December, then the undated row

### Requirement: REQ-ATT-RECORD-PATH-001 A source can link each record elsewhere in its app
A source with `recordPath` SHALL link each record's row to that path inside the app, `{field}` tokens filled from the
record and URL-encoded, when every token has a value; otherwise to `<action path>/<id>`. A path outside the app or with
`..` SHALL be dropped.

#### Scenario: appointment links to its client
- GIVEN `recordPath: "/clients/{customerId}"` on a Pipelinq source
- WHEN the appointment's customerId is `c1`
- THEN the row links to `/apps/pipelinq/clients/c1`
