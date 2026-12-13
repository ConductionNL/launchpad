## ADDED Requirements

### Requirement: REQ-TMPL-024 The shipped template `conduction` follows board conduction/LpToday
LaunchPad SHALL ship a template `conduction` (in Dutch) that reproduces board `conduction/LpToday` with existing
widgets: a one-row title, the `today-first` hero, the counts "Mijn zaken" and "Klanttickets", the lists "Mijn taken",
"Vandaag", "Klanttickets" and "Mijn leads", the team (people widget, group `conduction-dienstverlening`) and "Van
Conduction" (announcements). Blocks without a data source SHALL NOT be placed with made-up numbers. REQ-TMPL-018 holds.

#### Scenario: Ruben installs the template for the service team
- GIVEN LaunchPad on cloud.conduction.nl with pipelinq
- WHEN Ruben runs `occ launchpad:template:install conduction` and gives it to the service team
- THEN a member of that team opens a dashboard that starts with the title, then the hero, then the two counts
- AND every list reads that member's own tasks, tickets and open leads
- AND "Naar mijn zaken" and the "Mijn zaken" figure open that member's tickets in pipelinq, and nothing on the page reads dossiq

@e2e exclude Needs pipelinq data on the instance; pinned by ShippedTemplateServiceTest and ConductionBoardsTest.

### Requirement: REQ-TMPL-026 "Mijn leads" lists the reader's open leads
The `conduction` template SHALL place "Mijn leads" where the board draws it: an `object-list` on pipelinq `lead` with
`assignee` `@me` and status `open`, largest value first, each row the lead's title over its client's name, its stage as
a badge, its value as an amount and its next step (the earliest open pipelinq task of the lead, title and date). A row
SHALL open the lead in pipelinq. Under the list it SHALL write the open sum and the sum weighted by each lead's stage
probability, as amounts rounded to hundreds, beside "Alle leads". "Pijplijn Uitbreidingen" SHALL open pipelinq's board
on the pipeline `uitbreidingen-bij-klanten`.

#### Scenario: Noor's leads
- GIVEN pipelinq with the `conduction` example set
- WHEN Noor de Vries opens "Vandaag"
- THEN "Mijn leads" lists Uitbreiding met Decidiq, Learniq voor 640 medewerkers, Filinq naast OpenCatalogi and Dossiq naar 120 gebruikers in that order
- AND the first row reads Gemeente Zuiddrecht, Offerte, € 24.000 and Offerte Decidiq versturen with its date
- AND the footer reads "Open: € 58.700 · gewogen € 24.300" beside "Alle leads"

#### Scenario: From the card into pipelinq
- GIVEN Noor's "Mijn leads"
- WHEN she clicks Uitbreiding met Decidiq
- THEN pipelinq opens that lead
- AND "Pijplijn Uitbreidingen" links to `/index.php/apps/pipelinq/pipeline?pipeline=uitbreidingen-bij-klanten`

@e2e exclude Needs pipelinq data on the instance; pinned by ConductionBoardsTest and ShippedTemplateServiceTest.

### Requirement: REQ-TMPL-025 The shipped template `commonground-werkplek` follows board commonground/LpWorkspace
LaunchPad SHALL ship a template `commonground-werkplek` (in Dutch) that reproduces board `commonground/LpWorkspace`:
the title, the `today-first` hero (cases due this week and unread mail, "Naar mijn zaken", "Mijn agenda", "Vandaag
eerst" from dossiq deadlines and the calendar), "Agenda", "Mijn zaken met een termijn", "Postvak", "Recente
bestanden", "Je apps", "Mededelingen" and the team. It names no operator or hosting partner.

#### Scenario: A DAWO workspace starts from the template
- GIVEN the template installed on a Common Ground workspace with dossiq and Mail
- WHEN an employee opens the dashboard made from it
- THEN the hero greets them and lists what comes first today
- AND the page shows no organisation name the template brought along

@e2e exclude Needs dossiq and Mail on the instance; pinned by ShippedTemplateServiceTest and ConductionBoardsTest.
