# Proposal: kvk-team-lead-greeting-band

## Why
compdiff kvk 20261202-2158 on board kvk/LpTeamLead flags the greeting high: titleY 140.2 live against 135 on the
board. The summary sentence under it runs at line-height 1.4 (17px, 23.8px line) where the board draws 1.2 (20.4px),
and the centred block sits a few pixels low in the band.

## What changes
- Generic: the title widget's summary line reads `--lp-title-summary-line-height`, default `1.4` (today's value). A
  placement sets it through `styleConfig.cssVars`. Every page that does not set it renders as before.
- kvk configuration (data/demo-seed/kvk-boards.json, teamleider title placement):
  `styleConfig.cssVars["--lp-title-summary-line-height"] = "1.2"` and `content.blockOffset = -3.5`
  (the existing option: moves the centred text and figures up 3.5px).

Shrinking the sentence by 3.4px lifts the centred heading 1.7px; the offset lifts it 3.5px more, 5.2px in total.
Zuiddrecht, La Frankendesk and the other kvk pages are untouched.
