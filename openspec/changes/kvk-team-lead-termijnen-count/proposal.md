# kvk team lead: Termijnen in gevaar count and outlined actions

## Why
Board kvk/LpTeamLead shows "Termijnen in gevaar 6" (the total in grey 15px after the title) and each row's action as an
outlined 32px button (`.k-btn-3`). The live card had neither.

## What changes
Configuration only, in the kvk example set (data/demo-seed/kvk-boards.json, teamleider "Termijnen in gevaar"):
`content.headerCount: true`, the `--cn-widget-count-*` placement variables that draw the total as plain grey text, and
`bordered: true` on the Actie column's nextAction. Uses the generic nextcloud-vue options from #2668
(openspec object-list-header-count); inert until a release containing it reaches the lock.
