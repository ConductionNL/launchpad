# KvK team lead: Actie buttons dark text on a light grey border

## Why
compdiff 20261202-2158 kvk/LpTeamLead flags the four Actie buttons of "Termijnen in gevaar": the board draws them with #343434 text and a #bebebe border, live they are cobalt (thematiq's tertiary button colour) with a #949494 border.

## What changes
Configuration only, kvk-boards.json teamleider Termijnen placement `styleConfig.cssVars`:
- `--cn-next-action-color: var(--kvk-basis-color-default-color-default, var(--color-main-text))` (nextcloud-vue #2691)
- `--cn-next-action-border-color: var(--kvk-basis-form-control-read-only-border-color, var(--color-border-dark))` (existing variable)
Other sets and pages unchanged.
