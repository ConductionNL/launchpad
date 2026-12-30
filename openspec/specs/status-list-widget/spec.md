---
status: done
---

# Status list widget Specification

## Purpose

A widget that lists a few named states, each with a line of context and a coloured value, written by the dashboard's
owner (board LpManagement's Compliance and Security and access cards). It reads no source.

## Requirements

### Requirement: REQ-STL-001 A status list shows rows with a coloured value

The `status-list` widget SHALL show, under its title, one row per entry of `content.rows`: the label (14 px, semibold),
an optional muted line under it (`note`), and the value (`value`) in a pill whose colour follows `tone`: `ok` (green),
`warn` (orange), `bad` (red) or `neutral` (grey; also for an unknown tone), as board LpManagement draws its Compliance
and Security and access cards. A row without a label SHALL NOT show. `content.link` ({label, href}) SHALL show as a link
under the rows when it has both. The widget reads no source: the rows are what its owner wrote. Its texts (label, note,
value and the link's text) SHALL hold a value per dashboard language (REQ-WTL-008). With no rows it SHALL say how to add
them.

#### Scenario: Compliance as the board draws it

- **GIVEN** a status list titled Compliance with the row "Woo requests on time", note "41 of 46 within the term",
  value "89%", tone `bad`
- **WHEN** the management dashboard is opened
- **THEN** the row shows its label, the note under it, and "89%" in a red pill

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/StatusListWidget.spec.js 'draws each row with its note and its value in a pill of its tone, and the link under the rows' (vitest: the row holds the label and the note, and "89%" sits in a pill with tone `bad`; the red colour itself follows the tone attribute and is not asserted)

#### Scenario: A link under the rows

- **GIVEN** a status list with `link` {label "View accounts without MFA", href "/index.php/settings/users"}
- **THEN** the link shows under the last row

@e2e exclude covered by StatusListWidget.spec.js 'draws each row with its note and its value in a pill of its tone, and the link under the rows' (vitest: the link element carries the configured href) and 'says how to fill it when it has no rows, and shows no link without an address'

### Requirement: REQ-STL-002 The rows are written in the widget settings

The widget's settings SHALL list its rows, each with Label (required), Line under the label, Value and Colour, and
offer Add row and Remove row, and the link's text and address. Only rows with a label SHALL be stored; the link SHALL be
stored only with a text and an address. A list without rows MAY be saved: it then says on the dashboard how to add
them.

#### Scenario: Add and remove rows

- **GIVEN** the settings of a status list with two rows
- **WHEN** the owner adds a row, leaves it empty and removes the first row
- **THEN** the stored content holds the second row only
