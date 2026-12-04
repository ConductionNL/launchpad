# Proposal: kvk-team-lead-band-figures

## Why
compdiff kvk 20261203-0634 (launchpad 383a045), board kvk/LpTeamLead:
- The greeting still sits 5.2px low and the summary line still measures 23.8 (board 20.4). The fix in
  kvk-team-lead-greeting-band set `--lp-title-summary-line-height` through `styleConfig.cssVars`, but CnWidgetWrapper
  passes only `--cn-*` names, so the variable never reached the widget.
- The four figure numbers are drawn in the body font at line-height 1.1; the board draws them in the heading font at 1.2.
- "termijnen deze week" is drawn in Nextcloud's warning text colour (rgb 102, 71, 0); the board uses KVK orange #f56600.

## What changes
- Generic: the title widget's summary line-height reads `--cn-title-summary-line-height` (default 1.4, unchanged), a
  name `styleConfig.cssVars` passes. The old `--lp-` name never took effect anywhere.
- KVK configuration only (data/demo-seed/kvk-boards.json, teamleider title placement):
  `--cn-title-summary-line-height: 1.2`, `--cn-header-figure-value-font-family: var(--kvk-basis-heading-font-family)`,
  `--cn-header-figure-value-line-height: 1.2` (nextcloud-vue header-figure-value-font, #2708),
  `blockOffset: -9` (was -3.5), and the "termijnen deze week" value in `--kvk-basis-color-warning-color-default`.
