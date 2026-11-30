## ADDED Requirements

### Requirement: A bar list can draw as a filter list with its total (REQ-CHARTP-004)

A `bar-list` chart placement SHALL pass `barListFilter`, `barListTotal` and `footnote` from its content to the chart, so a filtering dashboard draws a total line over the rows, the chosen row bold with a darker bar, and a caption under a rule.

#### Scenario: LpDemoDrilldown Provincies

- **GIVEN** the drilldown showcase with Utrecht chosen
- **THEN** the Provincies card reads "Totaal 50.000 meldingen" over twelve rows, Utrecht is bold with a darker bar, and the caption "Klik op een provincie: de gemeenten, wijken en statussen volgen." sits under a rule
