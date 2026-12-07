## ADDED Requirements

### Requirement: The kvk team lead's team card lists seven people as plain text

The kvk teamleider "Team vandaag" SHALL list at most seven people, as plain text without profile links.

#### Scenario: The team lead views Mijn team in the kvk set
- **GIVEN** the kvk-boards seed is loaded and launchpad's lock carries nextcloud-vue 6b7cc25
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** "Team vandaag" shows seven rows with dark names and grey roles, none underlined
