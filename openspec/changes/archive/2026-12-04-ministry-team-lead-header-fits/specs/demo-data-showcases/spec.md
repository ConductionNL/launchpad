## ADDED Requirements

### Requirement: The ministry team lead's header holds its figures below the summary

The voorbeeldzaken-boards seed SHALL give the team lead's title widget the rows its board draws: the date line,
the greeting, the summary sentence and the figure tiles below the summary, inside the widget's cell. A figure
value or chart fill coloured by a token set SHALL fall back to a Nextcloud colour meant for text or elements,
never to the light error background.

#### Scenario: Hans opens Mijn team with live counts

- **GIVEN** the voorbeeldzaken-boards seed and the voorbeeldzaken example set are loaded
- **WHEN** hans.koster opens "Mijn team"
- **THEN** the date line, the greeting, the summary sentence and the figure tiles sit inside the title widget's cell
- **AND** the figure tiles sit below the summary sentence

#### Scenario: No token set is applied

- **GIVEN** the rijkshuisstijl token set is not applied
- **WHEN** a user opens Wouter's Vandaag or Hans's Mijn team
- **THEN** the "at risk" figure values are drawn in Nextcloud's error text colour, readable on the white tile
