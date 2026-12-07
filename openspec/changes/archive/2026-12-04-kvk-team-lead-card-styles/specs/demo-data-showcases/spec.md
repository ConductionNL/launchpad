## ADDED Requirements

### Requirement: The team lead cards carry the board's per-card line, corners and title size

The kvk-boards seed SHALL give the teamleider dashboard's placements the per-card style of board kvk/LpTeamLead
through `styleConfig.cssVars`: a negative (red) top line on "Termijnen in gevaar"; a 1px border-colour top line,
8px corners and an 18px title on "Team vandaag" and "Agenda"; an 18px title on "Nieuws van KVK".

#### Scenario: The team lead opens Mijn team under the kvk set

- **GIVEN** the kvk-boards seed is loaded and the kvk token set is active
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** "Termijnen in gevaar" has a red top line
- **AND** "Team vandaag" and "Agenda" have a hairline top, 8px corners and an 18px title
- **AND** "Werkvoorraad per medewerker" keeps the 4px orange line

#### Scenario: Another set ignores the properties

- **GIVEN** the zuiddrecht token set is active
- **WHEN** the same dashboard renders
- **THEN** its cards look as they did before, since no zuiddrecht rule reads `--cn-widget-accent-*`
