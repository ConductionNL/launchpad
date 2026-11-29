# Delta: office-tiles

## MODIFIED Requirements

### Requirement: The add flow offers an office tile pack built from what the server has (REQ-OFT-001)

The App or link tile form's app list MUST offer the office tiles: a "New ..." tile for each file creator the server's
office apps register, and tiles for Files, Mail, Calendar, Contacts and Talk when those apps are enabled for the user. It
MUST NOT list an app the user cannot open. The Add widget dialog MUST NOT have an Office kind or an "Office tiles" card of
its own: an office tile is an App or link tile.

#### Scenario: Office tiles on a server with Nextcloud Office

- **GIVEN** Nextcloud Office, Mail and Calendar are enabled and Contacts is not
- **WHEN** Pieter opens Add widget while editing "Mijn werkplek"
- **THEN** the dialog has no Office kind and no "Office tiles" card
- **AND WHEN** he chooses "App or link tile" and "An app"
- **THEN** the list holds "New document", "New spreadsheet", "New presentation", "Files", "Mail" and "Calendar"
- **AND** there is no "Contacts" row
