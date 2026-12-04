## ADDED Requirements

### Requirement: REQ-DEMO-016 A seed on existing accounts may choose their start dashboard

A seed with `"accounts": "existing"` SHALL write a dashboard's `defaultFor` users' chosen start dashboard, as any seed
does, without creating or changing those accounts. Each `defaultFor` user SHALL be listed under the seed's `users`.

#### Scenario: A registratiemedewerker opens launchpad

- **GIVEN** the example set `kvk` ran and `occ launchpad:demo:load --seed kvk-boards` ran after it
- **WHEN** `sanne.verhoeven` opens `/apps/launchpad/`
- **THEN** she sees the group dashboard of `kvk-registratie` (board kvk/LpStart), not the default template or Vandaag

#### Scenario: A KCC colleague opens launchpad

- **GIVEN** the same install
- **WHEN** `esmee.vos` opens `/apps/launchpad/`
- **THEN** she sees the group dashboard of `kvk-kcc`
