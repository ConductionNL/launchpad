# chart-presets Specification

## Purpose
A pie chart and a graph an author can pick and fill without knowing chart types.

## Requirements

### Requirement: A pie chart is a donut with its total in the centre (REQ-CHARTP-001)

The `pie-chart` widget SHALL draw a donut with a legend that writes each slice's value, and the total of the slices
in the centre.

#### Scenario: Cases per status

- **GIVEN** a pie chart with In behandeling 138, Wacht op aanvrager 74, Wacht op advies 46 and Afgerond 54
- **THEN** the donut shows four slices, the legend names each with its value, and the centre says Total 312

### Requirement: A graph draws bars and lines (REQ-CHARTP-002)

The `graph` widget SHALL draw bars over time from a register query, and from entered values any number of named
series, each as bars or a line, in one chart with axes and a legend.

#### Scenario: Applications and decisions per month

- **GIVEN** a graph with axis labels April to September, a series "Aanvragen" as bars and "Besluiten" as a line
- **THEN** one chart shows the bars and the line over the six months, with a legend naming both

### Requirement: A chart reads a register query or entered values (REQ-CHARTP-003)

Both forms SHALL offer "A register query", edited by the shared chart form, and "Values you enter". Entered values
SHALL be saved in the placement and SHALL NOT make the chart read a register. A form SHALL not save without a
register query, or without at least one labelled value (pie chart) or axis labels and one named series (graph).

#### Scenario: Entered values

- **WHEN** an author picks "Pie chart", chooses "Values you enter" and enters two labelled values
- **THEN** the chart shows those two slices and reads no register

### Requirement: A bar list can draw as a filter list with its total (REQ-CHARTP-004)

A `bar-list` chart placement SHALL pass `barListFilter`, `barListTotal` and `footnote` from its content to the chart, so a filtering dashboard draws a total line over the rows, the chosen row bold with a darker bar, and a caption under a rule.

#### Scenario: LpDemoDrilldown Provincies

- **GIVEN** the drilldown showcase with Utrecht chosen
- **THEN** the Provincies card reads "Totaal 50.000 meldingen" over twelve rows, Utrecht is bold with a darker bar, and the caption "Klik op een provincie: de gemeenten, wijken en statussen volgen." sits under a rule

@e2e exclude the figures and the caption are content of the showcase board, which needs a loaded demo seed. The drawing itself (total line over every group, chosen row bold with a darker bar, caption under a rule) is tests/e2e/chart-bar-list-filter.spec.ts, on a fixture of 45 meldingen.

#### Scenario: A cut filter list still totals every group

- **GIVEN** a bar-list filter over 45 meldingen in six provinces, cut after four rows
- **WHEN** it renders at 1440 px
- **THEN** the total line MUST read "Totaal 45 meldingen" over four rows
- **AND** each row MUST be 32 px tall with a 150 px label and an 18 px bar
- **AND** the caption MUST stand under the rows, under a 1 px rule

#### Scenario: The chosen row is bold with a darker bar and no ring

- **GIVEN** the same bar-list filter
- **WHEN** a reader clicks the first row
- **THEN** that row MUST be bold, its bar darker than before, and it MUST NOT draw a ring

### Requirement: A bar list can show an initials avatar per row

A content-based chart placement with `chartKind: 'bar-list'` and `content.barListAvatars: true` SHALL hand
`barListAvatars` to the chart widget, which draws an initials avatar before each row label. Without the key the
placement SHALL hand nothing, so the bar list is unchanged.

#### Scenario: Avatars switched on

- **GIVEN** a bar-list placement with `barListAvatars: true`
- **WHEN** the page renders the chart
- **THEN** the chart widget receives `barListAvatars` true

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/ChartPresets.spec.js 'hands content.barListAvatars through to the bar list' (vitest)

#### Scenario: Default

- **GIVEN** a bar-list placement without `barListAvatars`
- **WHEN** the page renders the chart
- **THEN** the chart widget receives no `barListAvatars`

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/ChartPresets.spec.js 'hands content.barListAvatars through to the bar list' (vitest)
