# kvk team lead: Termijnen in gevaar rows without the unread marking

## Why
compdiff kvk/LpTeamLead (20261203-0813): the board draws each case title without a dot and the Onderneming,
KVK-nummer and Behandelaar cells in regular weight. Live every row is unread for the team lead, so the table draws
the unread dot and a bold row.

## What changes
The kvk teamleider "Termijnen in gevaar" object-list sets `showUnreadRows: false` (nextcloud-vue #2729, generic
object-list option, default on). Inert until launchpad's lock carries a nextcloud-vue release with #2729.
