## ADDED Requirements

### Requirement: A demo seed marks the current tour seen for its whole cast
`launchpad:demo:load` SHALL mark the getting-started tour as seen for every user the seed lists and every member of every group the seed declares, except a first-run user, at the newer of the seed's `walkthroughSeenVersion` and `src/manifest.json`'s `walkthrough.version` (the manifest's alone when the seed names none). It SHALL NOT lower a version a user already has.

#### Scenario: A seed written for an older tour
- **GIVEN** the manifest's tour is version 3, the zuiddrecht-boards seed says 2, and marleen.postma is in its group medewerkers without being listed
- **WHEN** the seed is loaded
- **THEN** marleen.postma and every listed user have seen tour 3, and the first-run user has seen none

#### Scenario: A user who saw a newer tour
- **GIVEN** a user who has seen tour 4
- **WHEN** a seed for tour 3 is loaded
- **THEN** the user keeps tour 4
