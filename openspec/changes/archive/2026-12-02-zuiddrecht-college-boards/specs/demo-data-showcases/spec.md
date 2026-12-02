## ADDED Requirements

### Requirement: REQ-DEMO-028 The school example set has a start page per role

The seed `zuiddrecht-college-boards` SHALL write, on the accounts of learniq's example set `vo`, a start page for a
teacher (group `instructors`), a mentor, a pupil and the pupil administration, each the chosen start dashboard of a
person of the set, in Dutch with an English translation, without creating or changing an account.

#### Scenario: A teacher opens launchpad

- **GIVEN** `occ learniq:example-set:load vo` ran and `occ launchpad:demo:load --seed zuiddrecht-college-boards` ran after it
- **WHEN** `vo-docent-03` or `vo-docent-12` opens `/apps/launchpad/`
- **THEN** she sees the instructors' page Mijn werkdag with Vandaag eerst, Mijn werk and Van de school

#### Scenario: A pupil opens launchpad

- **GIVEN** the same install
- **WHEN** `vo-leerling-121` opens `/apps/launchpad/`
- **THEN** she sees Mijn dag with her hand-ins and tests from learniq and a link to Mijn Zuiddrecht

#### Scenario: The seed runs before the school set

- **GIVEN** learniq's `vo` set did not run
- **WHEN** `occ launchpad:demo:load --seed zuiddrecht-college-boards` runs
- **THEN** it stops and names the missing accounts, and writes nothing
