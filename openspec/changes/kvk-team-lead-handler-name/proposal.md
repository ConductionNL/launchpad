# kvk team lead: Behandelaar as a plain name

## Why
On board kvk/LpTeamLead the Behandelaar column of "Termijnen in gevaar" shows the handler's name as plain text. Live
it drew an initials badge beside the name.

## What changes
kvk-boards.json teamleider "Termijnen in gevaar", Behandelaar column: `widgetProps.picture: false`. Configuration
only; it uses nextcloud-vue #2685 (avatar-cell-name-only) and is inert until a release containing it reaches the lock.
