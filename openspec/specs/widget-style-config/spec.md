# widget-style-config Specification

## Purpose
compdiff kvk 20261203-1134, board kvk/LpTeamLead, Doorlooptijd per zaaktype: the case type past the 5-day norm draws its
bar in KVK orange rgb(245, 102, 0) with its value 6,5 in dark text; live draws the library's warning colours
(fill rgb(166, 86, 0), value in warning text). A placement's styleConfig.cssVars passes only --cn-* names, so it cannot
reach --color-element-warning.

## Requirements

### Requirement: A placement can colour the bars past a chart's norm

A widget placement SHALL be able to set `--cn-chart-bar-over-norm-fill` and `--cn-chart-bar-over-norm-value-color` in
its styleConfig.cssVars. A bar-list row past its norm in the warning tone SHALL draw its fill and its value in those
colours. When a placement sets neither, the row SHALL keep the library's warning colours.

#### Scenario: The kvk team lead lead-time chart
- **GIVEN** the kvk teamleider Doorlooptijd placement with the fill set to the kvk warning token and the value to the main text colour
- **WHEN** a case type averages 6,5 working days against a norm of 5
- **THEN** its bar is KVK orange and its value 6,5 is in dark text

@e2e exclude covered by src/components/__tests__/WidgetWrapper.kvkLeadTimeChart.spec.js 'the seed colours its over-norm bars with the kvk warning token and the value in the main text colour' and 'an over-norm row in the warning tone reads exactly those two variables' (vitest; the token's orange is the kvk set's, in thematiq)

#### Scenario: A placement without the variables
- **GIVEN** a bar-list placement with a norm and no over-norm variables
- **WHEN** a row passes the norm
- **THEN** it keeps the library's warning fill and value colours

@e2e exclude covered by src/components/__tests__/WidgetWrapper.overNormColours.style.spec.js "falls back to exactly the library's own warning fill and value colours" and 'applies only to over-norm rows in the warning tone' (vitest)
