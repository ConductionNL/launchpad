# Delta: demo-data-showcases

## ADDED Requirements

### Requirement: A demo seed filters only on tokens the page resolves

Every `@`-token in a shipped demo seed's widget filters SHALL be one
nextcloud-vue's filter-token resolver knows (`@me`, `@myGroups`, `@myTeam`,
`@now`, `@today`, `@today±Nd`, the period starts and ends, `@currentFiscalYear`,
`@objectId`, and the `@range.`, `@object.`, `@workspace.`, `@config.`,
`@context.` and `@resolved.` paths), so no tile filters on a literal token
string.

#### Scenario: The Zuiddrecht deadlines tile

- **GIVEN** pieter has open dossiq cases with a deadline in the next seven days
- **WHEN** he opens his "Today" board
- **THEN** the "due this week" tile counts those cases
