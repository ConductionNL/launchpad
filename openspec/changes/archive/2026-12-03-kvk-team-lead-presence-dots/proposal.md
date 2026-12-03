# Proposal: kvk-team-lead-presence-dots

## Why
Board kvk/LpTeamLead "Team vandaag" marks each person's presence with a dot and a colour: Aanwezig green (#2d7c31),
Thuis petrol (#00526e), Verlof grey (#757575), no emoji; initials on #e6f2f5 in petrol. Live Thuis is green with a
house emoji and Verlof orange (coordinator fix list kvk 20261202-2158).

## What changes
Configuration only, in data/demo-seed/kvk-boards.json (teamleider, Team vandaag), using nextcloud-vue #2698
(people-status-look): `statusMarker: "dot"`, `statusIcons: false`, `statusTones: { "Thuis": "info", "away": "muted" }`,
and the tone and initials colours from kvk tokens through `--cn-people-status-*-color` and
`--cn-people-list-initials-bg/-fg`. Inert until a nextcloud-vue release with #2698 reaches the lock.
