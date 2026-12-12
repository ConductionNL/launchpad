## ADDED Requirements

### Requirement: REQ-TMPL-024 The shipped template `conduction` follows board conduction/LpToday
LaunchPad SHALL ship a template `conduction` (`data/templates/conduction.json`, in Dutch) that reproduces board
`conduction/LpToday` of the design system with existing widgets, with the `today-first` hero (REQ-TFW-001) at the top:
a one-row title widget, the hero (greeting, a sentence of the reader's open tasks and the tickets waiting on them,
"Naar mijn zaken" to the pipelinq tickets and "Agenda", "Vandaag eerst" from pipelinq tickets and the calendar), the
counts "Mijn zaken" (the reader's pipelinq tickets in progress) and "Klanttickets", the lists "Mijn taken" (the reader's CalDAV tasks), "Vandaag" (calendar), "Klanttickets" and "Mijn
klanten" (pipelinq), the team (people widget, group `conduction-dienstverlening`) and "Van Conduction"
(announcements). The board's blocks without a data source (upgrades planned, uptime, app store installs, response time,
apps and users per customer) SHALL NOT be placed with made-up numbers. The rules of REQ-TMPL-018 hold: no target
groups, not the default, every list hides where its register is not here, every field it names exists in its schema.

#### Scenario: Ruben installs the template for the service team
- GIVEN LaunchPad on cloud.conduction.nl with pipelinq
- WHEN Ruben runs `occ launchpad:template:install conduction` and gives it to the service team
- THEN a member of that team opens a dashboard that starts with the title, then the hero, then the two counts
- AND every list reads that member's own tasks, tickets and customers
- AND "Naar mijn zaken" and the "Mijn zaken" figure open that member's tickets in pipelinq, and nothing on the page reads dossiq

@e2e exclude Needs pipelinq data on the instance; pinned by ShippedTemplateServiceTest and ConductionBoardsTest.

### Requirement: REQ-TMPL-025 The shipped template `commonground-werkplek` follows board commonground/LpWorkspace
LaunchPad SHALL ship a template `commonground-werkplek` (in Dutch) that reproduces board `commonground/LpWorkspace`, the
DAWO workspace: the title, the `today-first` hero (cases with a deadline this week and unread mail in one sentence, "Naar
mijn zaken" and "Mijn agenda", "Vandaag eerst" from dossiq deadlines and the calendar), "Agenda", "Mijn zaken met een
termijn", "Postvak" (Nextcloud Mail's unread widget), "Recente bestanden", "Je apps", "Mededelingen" and the team. It
names no operator or hosting partner.

#### Scenario: A DAWO workspace starts from the template
- GIVEN the template installed on a Common Ground workspace with dossiq and Mail
- WHEN an employee opens the dashboard made from it
- THEN the hero greets them and lists what comes first today
- AND the page shows no organisation name the template brought along

@e2e exclude Needs dossiq and Mail on the instance; pinned by ShippedTemplateServiceTest and ConductionBoardsTest.
