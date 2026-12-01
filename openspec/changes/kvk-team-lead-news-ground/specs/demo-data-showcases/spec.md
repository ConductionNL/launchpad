## ADDED Requirements

### Requirement: The team lead's news stands on the page ground as article cards

The kvk-boards seed SHALL place "Nieuws van KVK" on the teamleider dashboard as the announcements widget on the page
ground, showing two announcements as stacked cards with an 18px heading and an "Alle berichten" link.

#### Scenario: The team lead reads the news

- **GIVEN** the kvk-boards seed is loaded
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** "Nieuws van KVK" has no card frame of its own
- **AND** shows two announcement cards stacked under its heading
