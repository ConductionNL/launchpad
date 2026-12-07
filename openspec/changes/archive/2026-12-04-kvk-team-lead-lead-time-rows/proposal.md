# Proposal: kvk-team-lead-lead-time-rows

## Why
Coordinator fix list kvk 20261202-2158, board kvk/LpTeamLead "Doorlooptijd per zaaktype": the board lists case types
from fast to slow, with short labels and no norm mark; the slowest bar fills about 93% of its track (6,5 of 7).
Live follows the endpoint's order, cuts the long case-type titles off and marks the norm on every track.

## What changes
Configuration only (data/demo-seed/kvk-boards.json, teamleider Doorlooptijd), using nextcloud-vue #2694 (a9bd6ba):
- `endpointSource.sort: "asc"`
- `endpointSource.labels`: Functionaris; Buitenlandse rechtspersoon; Inschrijving bv via notaris; Uitschrijving;
  Wijziging gegevens (for the dossiq kvk case-type titles)
- `barNorm: { value: 5, mark: false }` (rows past 5 still coloured)
- `barMax: 7`

Inert until launchpad's lock carries a nextcloud-vue release with a9bd6ba: unknown keys are ignored before that.
