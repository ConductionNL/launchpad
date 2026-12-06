# Delta: admin-templates

## ADDED Requirements

### Requirement: REQ-TMPL-022c The page answers a source whose register does not exist

When the page carries a dashboard (REQ-TMPL-022a), it SHALL carry the answer
"not here" for each hideable source (REQ-TMPL-022) whose register does not
exist on the instance, looked up without rights or organisation filters, and
the browser SHALL NOT ask OpenRegister about that source. The page SHALL NOT
answer a source whose register exists: the browser asks about it as before,
because whether OpenRegister answers 404 for it depends on the reader and the
schema. When the lookup fails for any other reason, or OpenRegister is not
there, the page SHALL answer nothing and the browser asks.

#### Scenario: A board with a list on an app that is not installed

- **GIVEN** the instance has dossiq and not decidiq, and the reader's start board holds hideable lists on dossiq/case and decidiq/decision
- **WHEN** the page loads
- **THEN** the page carries "not here" for decidiq/decision and the list on it is not shown
- **AND** no request for decidiq/decision is sent
- **AND** the question for dossiq/case is asked at boot as before
