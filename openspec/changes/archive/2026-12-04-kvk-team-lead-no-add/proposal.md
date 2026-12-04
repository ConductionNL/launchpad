# Proposal: kvk-team-lead-no-add

## Why
Board kvk/LpTeamLead draws "Termijnen in gevaar" as a read-only list: no Add button under the table. compdiff
(kvk-demo run 46646216698) lists an extra button "Toevoegen" on live: CnObjectListWidget's default create affordance,
on because the placement has a register and schema.

## What changes
Seed data only: the teamleider "Termijnen in gevaar" placement sets `content.allowCreate: false` (an existing generic
option of CnObjectListWidget). Other demos and pages untouched.
