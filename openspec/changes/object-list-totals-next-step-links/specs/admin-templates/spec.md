## MODIFIED Requirements

### Requirement: REQ-TMPL-026 "Mijn leads" lists the reader's open leads
The `conduction-sales` template SHALL place "Mijn leads" where the board `conduction/LpSales` draws it: an
`object-list` on pipelinq `lead` with `assignee` `@me` and status `open`, largest value first, each row the lead's
title over its client's name, its stage as a badge, its value as an amount and its next step (the earliest open
pipelinq `crmTask` of the lead, REQ-WDG-076). The list SHALL close with "Open: {sum} · gewogen {weighted}" computed
from the data (REQ-WDG-075): the value of all the reader's open leads, and that value weighted by the probability of
each lead's stage in its pipeline, rounded to hundreds. A row SHALL open the lead in pipelinq (REQ-WDG-077), and
"Alle leads" SHALL open pipelinq's leads. The seed `conduction-boards` carries the same list on its Sales dashboard.

The list moved from "Vandaag" to the Sales dashboard with the lean Vandaag of 20 December 2026 (boards
`conduction/LpToday` and `conduction/LpSales`), which also dropped the "Pijplijn Uitbreidingen" header link. The
mechanism for such a link stays (REQ-WDG-078); no shipped board places it.

#### Scenario: Noor's leads
- GIVEN pipelinq with the `conduction` example set
- WHEN Noor de Vries opens the Sales dashboard in Dutch
- THEN "Mijn leads" lists Uitbreiding met Decidiq, Learniq voor 640 medewerkers, Filinq naast OpenCatalogi and Dossiq naar 120 gebruikers in that order
- AND the first row reads Gemeente Zuiddrecht, Offerte, € 24.000 and "Offerte Decidiq versturen" with its date
- AND the list closes with "Open: € 58.700 · gewogen € 24.300" and "Alle leads"

#### Scenario: Leads open in pipelinq
- GIVEN the same page
- WHEN Noor clicks "Uitbreiding met Decidiq"
- THEN pipelinq opens that lead
- AND "Alle leads" opens `/index.php/apps/pipelinq/leads`

@e2e exclude Needs pipelinq data on the instance; pinned by ConductionBoardsTest and ObjectListHost.spec.js. Checked by hand on a seeded instance on 27 Dec 2026.
