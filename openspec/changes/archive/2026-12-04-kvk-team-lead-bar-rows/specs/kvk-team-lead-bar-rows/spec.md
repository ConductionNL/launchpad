## ADDED Requirements

### Requirement: The team lead's bar lists keep the board's row rhythm

The kvk-boards seed SHALL set the bar-list variables on the teamleider charts so "Werkvoorraad per medewerker" draws its
rows 48px apart and both bar lists draw 12px straight tracks with a 56px value column at weight 500.

#### Scenario: The team lead views Mijn team in the kvk set

- **GIVEN** the kvk-boards seed is loaded with a nextcloud-vue that reads the bar-list variables
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** the avatars in "Werkvoorraad per medewerker" are 48px apart and the tracks are 12px high and square
- **AND** bar lists on other pages keep their default rows
