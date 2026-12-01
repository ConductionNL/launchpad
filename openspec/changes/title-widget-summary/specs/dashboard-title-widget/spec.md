## ADDED Requirements

### Requirement: REQ-TTL-010 The title widget can say a sentence with live counts

A title widget whose content has `summary.text` and `summary.counts` SHALL show, under its heading, the text with each
`{name}` placeholder replaced by the live count of that named OpenRegister source the reader may read, written in the
count's `one` form for 1 and its `other` form otherwise, `{n}` being the number. The sentence SHALL show only once every
count is read, and SHALL be left out when any count does not answer. A title widget without a summary SHALL ask for no
count.

#### Scenario: The KCC page says what is waiting

- **GIVEN** a title widget whose summary counts the reader's open cases and KCC questions
- **WHEN** Esmee, with 7 open cases and 1 open question, opens the dashboard
- **THEN** the line under the greeting reads "Vandaag staan er 7 zaken op jouw naam, 1 vraag van het KCC ..."

#### Scenario: A count does not answer

- **GIVEN** a summary whose questions source is not installed
- **WHEN** the dashboard opens
- **THEN** no sentence is shown and no number is guessed
