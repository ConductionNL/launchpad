# Delta: admin-templates

## ADDED Requirements

### Requirement: REQ-TMPL-022a The source question of the first dashboard is asked at boot

The page SHALL ask whether each hideable source (REQ-TMPL-022) of the dashboard
it carries in its initial state is on the instance when the app boots, before
the dashboard view renders, once per source. The view SHALL use that answer
and SHALL NOT ask a second time.

#### Scenario: A board with a hideable list

- **GIVEN** the reader's start board holds an object-list with `hideWhenUnavailable: true` on dossiq/case
- **WHEN** the page loads
- **THEN** the question for dossiq/case leaves with the app's boot, the list still shows only after the answer, and no second question is sent
