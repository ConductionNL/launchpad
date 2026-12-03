## ADDED Requirements

### Requirement: The kvk team lead's Team vandaag list draws initials rows
The kvk example set's teamleider page SHALL configure "Team vandaag" with `listAvatar: "initials"` and the board's
row variables, so each row is a 32px initials badge, a 14px name at weight 500 over a 12px role, and the presence,
with 9px above and below.

#### Scenario: Seeded placement
- **GIVEN** the kvk example set is installed
- **WHEN** the teamleider page is read
- **THEN** its "Team vandaag" placement has `content.listAvatar` "initials" and `--cn-people-list-row-padding` "9px 0"
