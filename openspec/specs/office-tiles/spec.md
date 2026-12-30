# office-tiles Specification

## Purpose
Office tiles give a user ready-made tiles for the office suite the server has: one container with a "New ..." tile for each kind of document an installed office app can create, and a tile for each office app, so nobody sets them up one by one.

## Requirements

### Requirement: The add flow offers an office tile pack built from what the server has (REQ-OFT-001)

The App or link tile form's app list MUST offer the office tiles: a "New ..." tile for each file creator the server's
office apps register, and tiles for Files, Mail, Calendar, Contacts and Talk when those apps are enabled for the user. It
MUST NOT list an app the user cannot open. The Add widget dialog MUST NOT have an Office kind or an "Office tiles" card of
its own: an office tile is an App or link tile.

#### Scenario: Office tiles on a server with Nextcloud Office
@e2e exclude the CI fixture runs no office server, and an office app registers its file creators only against one

- **GIVEN** Nextcloud Office, Mail and Calendar are enabled and Contacts is not
- **WHEN** Pieter opens Add widget while editing "Mijn werkplek"
- **THEN** the dialog has no Office kind and no "Office tiles" card
- **AND WHEN** he chooses "App or link tile" and "An app"
- **THEN** the list holds "New document", "New spreadsheet", "New presentation", "Files", "Mail" and "Calendar"
- **AND** there is no "Contacts" row

### Requirement: A "New ..." tile creates a real document and never overwrites (REQ-OFT-002)

Clicking a "New ..." tile MUST ask for a name and folder, create the file from the office app's own blank template, choose a free name when the file exists, and open the new file in its editor.

#### Scenario: New document twice

- **GIVEN** Pieter's container "Office" has "New document"
- **WHEN** he clicks it, names the file "Notulen" and confirms
- **THEN** `Documents/Notulen.docx` is created from the editor's blank template and opens in the editor
- **AND WHEN** he does the same again, `Documents/Notulen (2).docx` is created and the first file is unchanged

@e2e exclude covered by OfficeTilesServiceTest::testCreateMakesTheFileFromTheBlankTemplate and ::testAnExistingNameGetsTheNextFreeNumber (phpunit; the name and folder dialog is the tile's, the file and its name are the service's)

#### Scenario: Unknown creator refused
@e2e exclude covered by tests/Unit/Service/OfficeTilesServiceTest.php::testAnUnknownCreatorIsRefused (the service refuses a creator it does not register with a 400 before any file is made) and tests/Unit/Controller/OfficeTilesControllerTest.php::testAnUnknownCreatorIsA400 (the endpoint answers 400 invalid_filename) (phpunit)

- **GIVEN** a request to `POST /api/office-tiles/create` naming a creator id the server does not register
- **WHEN** the server handles it
- **THEN** the response is 400 and no file is created
