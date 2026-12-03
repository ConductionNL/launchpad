# Proposal: kvk-team-lead-team-plain

## Why
Coordinator fix list kvk 20261202-2158, board kvk/LpTeamLead "Team vandaag": seven people as plain text (dark name,
grey role); live lists all eleven as blue underlined profile links, longer than the board's card.

## What changes
Configuration only (kvk-boards teamleider Team vandaag), using nextcloud-vue #2696 (6b7cc25):
`content.profileLinks: false` and `content.limit: 7`. Inert until launchpad's lock has a release with 6b7cc25.
