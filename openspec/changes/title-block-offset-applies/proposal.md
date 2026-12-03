# Proposal: title-block-offset-applies

## Why
compdiff kvk 20261203-0634 on board kvk/LpStart (launchpad 383a045) still flags the greeting at titleY 148.7 against
135, unchanged since `content.blockOffset` went from -12 to -26. The offset never reached a live page: outside edit
mode `src/styles/workspace.css` resets the title block's padding to `0 <inline inset>`, which drops the
`--lp-title-block-*-padding` the offset writes. The same report flags the three figure numbers (Roboto at line height
1.1 with -0.01em tracking where the board draws the heading face Ciutadella at 1.2 and no tracking, 3 high), the
deadline figure in a dark amber where the board draws the set's warning orange, and the team strip title 32.4px from its
top against 28.5.

## What changes
Generic (launchpad):
- The view-mode padding reset of the title widget keeps `var(--lp-title-block-start-padding, 0)` and
  `var(--lp-title-block-end-padding, 0)`, so `content.blockOffset` works outside edit mode too. Both are unset unless a
  placement sets `blockOffset`; only the kvk seed does.
- `content.figureNumbersAsHeading` (default off): the figure numbers take the face of
  `--cn-title-figure-number-font-family` (default the inherited face), line height 1.2, no letter spacing.
- The summary line height also reads `--cn-title-summary-line-height` (a placement's `styleConfig.cssVars` passes only
  `--cn-*` names), falling back to `--lp-title-summary-line-height` and 1.4 as before.

kvk configuration (data/demo-seed/kvk-boards.json, registratie dashboard only):
- title: `blockOffset` -15 (was -26, never applied), `figureNumbersAsHeading: true`, cssVars
  `--cn-title-summary-line-height: 1.2`, `--cn-title-figure-number-font-family: var(--kvk-basis-heading-font-family, inherit)`;
  "termijnen deze week" `valueColor` `var(--kvk-basis-color-warning-color-default, var(--color-warning-text))`.
- team strip: `--cn-widget-single-row-padding` 14px 22px (was 18px 22px): 76px high, title 28.5px from the top.

Zuiddrecht and La Frankendesk set none of these; they render as before.
