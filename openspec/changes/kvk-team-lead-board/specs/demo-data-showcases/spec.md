## ADDED Requirements

### Requirement: REQ-DEMO-016 The kvk team lead start page follows board LpTeamLead

The seed `kvk-boards` SHALL give the team lead's start page the rows of board kvk/LpTeamLead: greeting, a row of
figures, the two bar lists side by side, "Termijnen in gevaar" across the full width, and "Team vandaag", "Agenda" and
"Nieuws van KVK" side by side in the last row. It SHALL do so as seed data only, leaving the shipped `teamleider`
template and every other seed unchanged.

#### Scenario: Ruud opens his start page

- **GIVEN** the example set `kvk` and the seed `kvk-boards` are installed
- **WHEN** `ruud.hofstede` opens Launchpad
- **THEN** "Termijnen in gevaar" spans the full width with the column "Onderneming" and the link "Open in Dossiq"
- **AND** "Team vandaag", "Agenda" and "Nieuws van KVK" share the last row, a third each

#### Scenario: Other stories keep their pages

- **GIVEN** the seed `zuiddrecht-boards`
- **WHEN** it is loaded after this change
- **THEN** its dashboards are the same as before
