## ADDED Requirements

### Requirement: REQ-DEMO-023 The zuiddrecht role users start on their role pages

The seed `zuiddrecht-boards` SHALL make each role dashboard the chosen start dashboard of the user its board is drawn
for: Team Vergunningen for `marieke`, Management information for `hanneke`, the Zuiddrecht intranet for `communicatie`.

#### Scenario: The team lead opens launchpad

- **GIVEN** `occ launchpad:demo:load` ran with the seed `zuiddrecht-boards`
- **WHEN** `marieke` opens `/apps/launchpad/`
- **THEN** she sees Team Vergunningen (board LpDepartment), not the organisation's Vandaag page

#### Scenario: The director and the communications team open launchpad

- **GIVEN** the same install
- **WHEN** `hanneke` opens `/apps/launchpad/`
- **THEN** she sees Management information (board LpManagement)
- **AND WHEN** `communicatie` opens `/apps/launchpad/`
- **THEN** they see the Zuiddrecht intranet (board LpIntranet)
