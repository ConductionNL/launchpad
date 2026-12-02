## ADDED Requirements

### Requirement: The kvk registratie team strip speaks the board's words
The kvk-boards seed's "Team registratie Utrecht" placement MUST word its presence line "{total} collega's, {present}
aanwezig" and MUST show "Ruud Hofstede is teamleider · " before the link "weekstart om 09:30 in kamer 3.08".

#### Scenario: Sanne opens her start page
- GIVEN the kvk-boards seed is loaded and 9 of 11 colleagues are present
- WHEN sanne.verhoeven opens her start page
- THEN the team strip reads "11 collega's, 9 aanwezig" and "Ruud Hofstede is teamleider · weekstart om 09:30 in kamer 3.08"
