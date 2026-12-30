# assigned-cases-widget Specification

## Purpose
The open cases assigned to the person viewing, with counts per status, on a dashboard.

## Requirements

### Requirement: The widget lists the viewer's open cases, deadline first (REQ-CASES-001)

The `assigned-cases` widget SHALL read the cases assigned to the viewer from the configured OpenRegister register and
schema with the viewer's own session, leave out cases with a final status, and list the first `limit` (default 4),
deadline first. Each case SHALL show its title as a link into the case app, its case number, its deadline (overdue
once passed) and its status in the colour of its status type. When there are more open cases than shown, a link SHALL
lead to the case list.

#### Scenario: Pieter's cases

- **GIVEN** Pieter has open cases "Kapvergunning Molenweg 4" (In behandeling, deadline today) and "Dakkapel
  Kerkstraat 12" (Wacht op aanvrager, 21 October)
- **WHEN** he opens a dashboard with "My cases"
- **THEN** both show, the one due today first, each with case number, deadline and status

@e2e exclude covered by src/services/__tests__/assignedCases.spec.js "asks OpenRegister for the viewer's cases, deadline first, with their status" (vitest: the read asks for `_order[deadline]=asc`, so the due-today case comes first) and src/components/Widgets/Renderers/__tests__/AssignedCasesWidget.spec.js "reads the viewer's cases from the dossiq register and lists the first four with deadline and status" (vitest: each row carries case number, deadline and status)

### Requirement: The widget counts the open cases per status (REQ-CASES-002)

Above the cases the widget SHALL show one count per status over the viewer's open cases.

#### Scenario: Counts

- **GIVEN** Pieter has 6 open cases "In behandeling" and 5 "Wacht op aanvrager"
- **THEN** the widget shows "In behandeling 6" and "Wacht op aanvrager 5"

@e2e exclude covered by src/services/__tests__/assignedCases.spec.js 'leaves closed cases out and counts the open ones per status' (vitest: open cases are counted per status label, with two statuses, and a closed case is left out); the sample there counts 2 and 1, not the 6 and 5 of the scenario

### Requirement: The widget names its data source (REQ-CASES-003)

The form SHALL name the register and the schema the widget reads, by default dossiq's `dossiq` and `case`, and the
number of cases, 1 to 20.

#### Scenario: Default source

- **WHEN** an author adds "My cases"
- **THEN** the form shows register `dossiq` and schema `case`

### Requirement: The widget is offered only with dossiq (REQ-CASES-004)

Launchpad SHALL find dossiq under every id it has had and never by one spelling. The picker SHALL offer "My cases" only
when dossiq is enabled for the viewer. Outside edit mode a placed widget, and every other widget whose app is not
enabled for the viewer, SHALL be left out of the grid. Links SHALL use the id dossiq is installed under.

#### Scenario: No dossiq
@e2e exclude the CI fixture installs dossiq for the browser jobs (e2e-additional-apps), so it cannot stage an instance without it

- **GIVEN** an instance without dossiq
- **WHEN** a person opens a dashboard holding "My cases"
- **THEN** the widget is not shown, and the picker does not offer "My cases"

### Requirement: The widget's counts and all-cases link are optional (REQ-CASES-005)

The `assigned-cases` widget MUST show the counts per status and the "All n open cases" link unless its content sets
`showCounts: false` or `showAllLink: false` respectively; with `showCounts: false` it MUST pass no counts to the list
and with `showAllLink: false` it MUST NOT render the link. Its form MUST keep content keys it does not edit.

#### Scenario: Defaults

- **GIVEN** an `assigned-cases` widget whose content sets neither key, and more open cases than its limit
- **WHEN** it renders
- **THEN** the counts per status and the "All n open cases" link MUST show

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/AssignedCasesWidget.spec.js 'shows the counts and the all-cases link by default' and 'reads the viewer's cases from the dossiq register and lists the first four with deadline and status' (vitest)

#### Scenario: Both off

- **GIVEN** an `assigned-cases` widget with `showCounts: false` and `showAllLink: false`
- **WHEN** it renders
- **THEN** the list MUST get no counts, still list its cases, and the link MUST NOT render

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/AssignedCasesWidget.spec.js 'leaves out the counts and the all-cases link when the content says so' (vitest)
