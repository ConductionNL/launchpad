# Attention widget: ruled rows with the app and the action at the end

## Why
Board LpStart ("Today first", zuiddrecht and `ds=baarn`) draws each attention item as one ruled row: a 4px severity
mark as tall as the text, the title over the reason, then the app tag and the action button at the end of the same
line. Live (seed `layout: "columns"`, `columns: 1`) put the app tag under the reason, drew the severity as the item's
whole left edge and left 12px between items instead of a rule (compdiff zuiddrecht-baarn 20261206-0822: Today first
firstRowInsetLeft 41 vs 25, card 350 vs 307px tall).

## What changes
- AttentionWidget takes `content.layout: "rows"`: ruled rows (a 1px rule between rows only), a severity mark span,
  text, app chip, action; no row filter. Generic: any dashboard can use it.
- The zuiddrecht demo seed's Start page "Today first" uses `layout: "rows"`.
- Without `layout: "rows"` every widget draws as before.
