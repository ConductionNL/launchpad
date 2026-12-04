# Initials avatars in the team lead's workload list

## Why
Board kvk/LpTeamLead shows "Werkvoorraad per medewerker" with a round initials avatar before each name and 48px rows.
nextcloud-vue #2663 added the generic bar-list option `barListAvatars` (default off) to CnChartWidget, but ChartHost
only hands a fixed list of chart keys through, so a placement cannot switch it on.

## What changes
- ChartHost: `barListAvatars` joins the keys a content-based chart placement hands to CnChartWidget.
- `data/demo-seed/kvk-boards.json`, dashboard `teamleider`, "Werkvoorraad per medewerker": `barListAvatars: true`.

Every other bar list is unchanged: no other seed sets the key. It takes effect once launchpad's lock carries a
nextcloud-vue release with #2663; before that the library ignores the unknown prop.
