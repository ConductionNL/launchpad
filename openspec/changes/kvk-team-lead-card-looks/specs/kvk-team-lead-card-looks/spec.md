# kvk-team-lead-card-looks Delta

## ADDED Requirements

### Requirement: The kvk team lead page draws its cards as its board does

The teamleider dashboard of the kvk story SHALL draw "Termijnen in gevaar" with
a top line in the set's negative colour, and "Team vandaag" and "Agenda" as
hairline cards with 8px corners and an 18px title, through the placements'
`styleConfig.cssVars`. The other widgets SHALL keep the kvk set's card.

#### Scenario: The deadline table has a red line

- **GIVEN** the kvk story seeded and the kvk set active
- **WHEN** ruud.hofstede opens his start page
- **THEN** "Termijnen in gevaar" has a 4px top line in the negative colour

#### Scenario: The bottom cards are hairline cards

- **GIVEN** the same page
- **WHEN** it renders
- **THEN** "Team vandaag" and "Agenda" have a 1px border all round, 8px corners and an 18px title
