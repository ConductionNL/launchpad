# Delta: admin-templates

## ADDED Requirements

### Requirement: REQ-TMPL-022b A hideable widget reads beside the source question

A widget that hides when its source is not here (REQ-TMPL-022) SHALL be
created and SHALL start its own reads while the page's question about its
source is still out, and SHALL keep its placeholder until both its first
content and the answer are in. When the answer is a 404 the widget SHALL be
hidden without ever having shown its content or its error.

#### Scenario: A board with a hideable list on an instance with the source

- **GIVEN** the reader's board holds an object-list with `hideWhenUnavailable: true` on dossiq/case and dossiq is installed
- **WHEN** the page loads
- **THEN** the list's own reads leave beside the source question, not after its answer
- **AND** the list shows once its rows and the answer are in

#### Scenario: The source is not here

- **GIVEN** the same board on an instance without dossiq
- **WHEN** the page loads
- **THEN** the list never shows its rows or its error line, and is hidden once the answer is in
