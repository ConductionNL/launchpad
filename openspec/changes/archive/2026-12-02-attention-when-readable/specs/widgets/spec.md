## ADDED Requirements

### Requirement: REQ-ATT-WHEN-001 An attention row's "when" is readable text
An attention widget SHALL draw the "when" column of an error row in the theme's error TEXT colour
(`--color-error-text`) and of a warning row in the warning TEXT colour (`--color-warning-text`), never in the status
background colours (`--color-error`, `--color-warning`), so the date meets WCAG 1.4.3 contrast on the card.

#### Scenario: urgent row on Nextcloud 34
- GIVEN an attention list in the list layout with an error row whose "when" reads "vandaag"
- WHEN it renders on Nextcloud 34 with the default theme
- THEN "vandaag" is drawn in #8A0000, not in #FFE7E7

#### Scenario: soon row
- GIVEN a warning row whose "when" reads "5 dec"
- THEN "5 dec" is drawn in the warning text colour (#664700 in the default theme)
