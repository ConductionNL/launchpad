---
status: done
---

# Dashboard create action Specification

## Purpose

A start page names what its reader creates, so the house style's top-bar create button can be named after it (boards
zuidwaard/LpSales, LpPlanner, LpFinance). A dashboard stores at most one create action; a demo seed writes it; the
start page declares it as a hidden link the top bar reads.

## Requirements

### Requirement: REQ-DCA-001 A dashboard may name one create action

A dashboard SHALL store at most one create action `{label, href}`. The label SHALL be a text of 1 to 64 characters or a map of language codes to such texts. The href SHALL be a path on this Nextcloud: it SHALL start with one `/`, contain no backslash, space or control character and be at most 512 characters, so an action never leads to another host. Anything else SHALL be refused. A dashboard without one SHALL carry `createAction: null` in its owner and viewer payloads; a dashboard with one SHALL carry it as stored. A copy of a dashboard SHALL keep its create action.

#### Scenario: The sales start page carries its action
- **GIVEN** the dashboard "Verkoop" stores `{label: {nl: "Nieuwe lead", en: "New lead"}, href: "/index.php/apps/pipelinq/leads?action=create"}`
- **WHEN** Joost Hermans opens it
- **THEN** the dashboard payload carries that `createAction`

@e2e exclude covered by DashboardSerializeGoldenTest::testTheViewerViewCarriesTheCreateAction (phpunit)

#### Scenario: Another host is refused
- **WHEN** a create action names `https://example.com/new` or `//example.com/new`
- **THEN** it is refused and nothing is stored

@e2e exclude covered by DashboardCreateActionTest::testAMalformedActionIsRefused (phpunit, the `another host` and `a protocol-relative href` cases)

### Requirement: REQ-DCA-002 A demo seed names each start page's create action

A demo seed dashboard MAY carry `createAction`. Loading the seed SHALL validate it (REQ-DCA-001) and refuse the dashboard when it is not valid; a text label SHALL be written as a language map of every language the seed ships, as the dashboard's other texts are. A seed dashboard without the key SHALL keep the stored value. The zuidwaard seed SHALL name Nieuwe lead (pipelinq) on `zuidwaard/LpSales`, Nieuwe klus (planninq) on `zuidwaard/LpPlanner` and Nieuwe factuur (shillinq) on `zuidwaard/LpFinance`, and none on `zuidwaard/LpOwner` and `zuidwaard/LpTechnician`, as the boards draw them.

#### Scenario: The finance page in both languages
- **GIVEN** the zuidwaard seed is loaded without `--lang`
- **WHEN** Femke Stam's start page "Financiën" is read
- **THEN** its create action label is `{nl: "Nieuwe factuur", en: "New invoice"}`

@e2e exclude covered by ZuidwaardBoardsTest::testTheStartPagesNameTheBoardsCreateButton (phpunit)

### Requirement: REQ-DCA-003 The start page declares its create action for the top bar

The start page SHALL declare the open dashboard's create action as one hidden link carrying `data-page-create`, its text the label in the reader's language (falling back to the dashboard's primary language) and its `href` the path under this Nextcloud's root. The link SHALL draw nothing and SHALL not be in the accessibility tree; the house style's create button in the top bar reads it as the page's own create action. Without a usable create action the page SHALL declare nothing.

#### Scenario: Nieuwe lead in the top bar
- **GIVEN** Joost Hermans' start page "Verkoop" with the create action Nieuwe lead and the zuidwaard house style
- **WHEN** he opens it in Dutch
- **THEN** the page holds one hidden `[data-page-create]` link "Nieuwe lead" to pipelinq's leads with the create dialog open
- **AND** the top bar's written create button reads Nieuwe lead

@e2e exclude covered by DashboardCreateAction.spec.js "REQ-DCA-003: declares the action as one hidden link in the reader's language" (vitest: one hidden `[data-page-create]` link, the Dutch label, the path under the root) and by thematiq's tests/vitest/headerCreate.spec.js "writes and shows the create action a page declares without app navigation" (vitest: the written top-bar button reads Nieuwe lead)

#### Scenario: The owner's page declares nothing
- **GIVEN** Marloes Verbrugge's start page "Het bedrijf vandaag" without a create action
- **THEN** the page holds no `[data-page-create]` link and the zuidwaard top bar draws no create button

@e2e exclude covered by DashboardCreateAction.spec.js "REQ-DCA-003: declares nothing with no create action" (vitest: no `[data-page-create]` link) and by thematiq's tests/vitest/headerCreate.spec.js "hides the button on an app without its own create button when the set asks for it" (vitest: the written button stays hidden until a create action exists)

@e2e exclude covered by ZuidwaardBoardsTest::testTheStartPagesNameTheBoardsCreateButton (phpunit)
