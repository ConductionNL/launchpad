# Delta: tiles

## MODIFIED Requirements

### Requirement: Tiles for services found on the server (REQ-TILE-044)

The "Choose the app" list of the App or link tile form (app-tile-widget REQ-APPTILE-004, board LpTegelToevoegen) SHALL
list web services that run on the server, that an administrator allowed for discovery and that have no tile yet, with
their state, port and when they were found; ticking one adds it as a link tile.

An administrator allows a service for discovery by putting it on the Services to discover list (Security tab, board
`LpBeheerBeveiliging`: a name and a web address per service, `GET`/`PUT /api/admin/discoverable-services`, launchpad
administrators only). The list has no mode: Launchpad SHALL ask only the addresses on that list, with one GET each, no
redirects, short timeouts and the answer kept for five minutes; it SHALL NOT scan ports or hosts, whatever the mode of
REQ-ASET-021 is. A listed service is found once it answers with an HTTP status below 500; it is then listed with its
state (Running, or Not responding when it stops answering), its port (the one its address names, else its scheme's)
and the time it first answered, in the reader's Nextcloud locale. Removing a service from the list forgets when it
was found. An entry without a name or a web address starting with http:// or https:// is refused with 400 and the
reason. The form reads the found services through `GET /api/tiles/found-services`, behind the same `tile.discover`
action as the app-menu discovery.

#### Scenario: Grafana found

- **GIVEN** Grafana answers on port 3000 and has no tile
- **WHEN** Pieter opens the App or link tile form on "An app"
- **THEN** Grafana is listed as Running and can be ticked

#### Scenario: Only the listed addresses are asked

- **GIVEN** the Services to discover list holds Grafana at http://localhost:3000 and Uptime Kuma at http://localhost:3001, and only Grafana answers
- **WHEN** Pieter opens the form on "An app"
- **THEN** launchpad asked those two addresses and no other
- **AND** Grafana is listed with port 3000 and the time it was found, and Uptime Kuma is not listed
@e2e exclude a browser test cannot observe which addresses the Nextcloud server asked, so "no other" has nothing to assert on; pinned by tests/Unit/Service/FoundServicesServiceTest.php testAServiceThatAnswersIsFound; the Grafana row is cited by tiles::grafana-found

#### Scenario: The list lives on the Security tab

- **WHEN** Noor opens `/settings/admin/launchpad#security`
- **THEN** the card Services to discover is shown with its table, the add form and Save, and `#general` has no such card

#### Scenario: An address that is not a web address is refused

- **WHEN** an administrator saves a service whose address is `ftp://files.example.org`
- **THEN** the save answers 400 saying it is not a web address starting with http:// or https://, and the list is unchanged
