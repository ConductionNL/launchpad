## ADDED Requirements

### Requirement: The kvk Dashboard writes mail and file rows as the board
The kvk-boards seed SHALL give the KCC Dashboard's Mail placement `itemTitle` `["{title}: {subtitle}", "{title}"]` and
`itemMeta` `"{since|relative:time-today}"`, and its Recente bestanden placement `itemMeta` `"{since|ago}"`.

#### Scenario: Mail on one line
- **GIVEN** the kvk-boards seed
- **THEN** the Mail placement's title template reads "{title}: {subtitle}" and its meta template the sent time
