# Delta for demo-data-showcases

## ADDED Requirements

### Requirement: A seed dashboard can carry its own CSS
A seed dashboard MAY set `customCss`. Loading the seed MUST store it cleaned and scoped to that dashboard's region
exactly as the look editor stores it (REQ-THM-003), MUST store nothing when nothing survives the cleaning, and MUST
leave the stored CSS alone when the key is absent.

#### Scenario: The CSS is scoped to the dashboard
- GIVEN a seed dashboard with uuid U and `customCss` `.grid-stack { max-width: 1216px; margin-inline: auto; }`
- WHEN the seed is loaded
- THEN the dashboard's stored CSS is that rule under `.launchpad-dashboard[data-dashboard-uuid="U"]`

#### Scenario: A dashboard without the key keeps none
- GIVEN a seed dashboard without `customCss`
- WHEN the seed is loaded for the first time
- THEN its stored CSS is empty

### Requirement: The zuiddrecht seed has a Start dashboard for board LpStart
The zuiddrecht seed MUST give Pieter a dashboard "Start" (not his default) laid out as board LpStart in a centred
1216 px grid: the title with greeting and date, Today first in one column, the section "My work", Calendar today beside
Continue where you were, From the organisation and the section "All apps" with the app links.

#### Scenario: Pieter opens the Start dashboard
- GIVEN the zuiddrecht seed is loaded
- WHEN Pieter opens `/apps/launchpad/dashboards/8a3e5c10-1f2b-4c3d-9e4f-00000000000a`
- THEN the Start dashboard is shown in a 1216 px column, and `/apps/launchpad/` still opens Today
