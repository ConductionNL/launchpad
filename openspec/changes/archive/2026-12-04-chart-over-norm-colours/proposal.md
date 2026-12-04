# Proposal: chart-over-norm-colours

## Why
compdiff kvk 20261203-1134, board kvk/LpTeamLead, Doorlooptijd per zaaktype: the case type past the 5-day norm draws its
bar in KVK orange rgb(245, 102, 0) with its value 6,5 in dark text; live draws the library's warning colours
(fill rgb(166, 86, 0), value in warning text). A placement's styleConfig.cssVars passes only --cn-* names, so it cannot
reach --color-element-warning.

## What changes
- Generic: WidgetWrapper reads `--cn-chart-bar-over-norm-fill` and `--cn-chart-bar-over-norm-value-color` for a
  bar-list row past its norm in the default warning tone. Their fallbacks are the library's own values, so a placement
  that sets neither renders exactly as today (Zuiddrecht, La Frankendesk).
- KVK configuration: the kvk teamleider Doorlooptijd placement sets the fill to the kvk warning token and the value to
  `var(--color-main-text)`.
