## MODIFIED Requirements

### Requirement: The demo's project work package cards read a project the demo's OpenProject has
Every `scope: "project"` work package placement of the zuiddrecht demo seed MUST name the OpenProject project
identifier `zuiddrecht`, the one project the demo's OpenProject seed creates.

#### Scenario: the Permits team page
- GIVEN the zuiddrecht demo with its OpenProject seeded
- WHEN Pieter opens the Permits team page
- THEN "Team work packages" lists the open work packages of project `zuiddrecht`, not a load failure
