## ADDED Requirements

### Requirement: The team lead's cards carry no overflow menu

The kvk-boards seed SHALL set `showActions: false` on every card of the teamleider dashboard, so no card draws the
widget overflow menu outside edit mode, as board kvk/LpTeamLead draws them.

#### Scenario: The team lead views Mijn team

- **GIVEN** the kvk-boards seed is loaded
- **WHEN** ruud.hofstede opens "Mijn team" outside edit mode
- **THEN** no card shows the "…" menu
- **AND** each card title sits at the top padding of its card
