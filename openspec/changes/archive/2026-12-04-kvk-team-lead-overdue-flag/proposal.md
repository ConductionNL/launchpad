# Overdue cases in the team lead's workload list

## Why
Board kvk/LpTeamLead "Werkvoorraad per medewerker": a person with cases over their deadline has a red bar and the
overdue count, grey, before the open count ("1 6"). The footnote explains it: "Het eerste getal is het aantal over tijd."
nextcloud-vue #2680 added the generic bar-list option `dataSource.groupBy.flag` (default off).

## What changes
- `data/demo-seed/kvk-boards.json`, dashboard `teamleider`, "Werkvoorraad per medewerker": `groupBy.flag` with filter
  `deadline < @today` and label "{n} over tijd"; footnote "Balk: open zaken. Het eerste getal is het aantal over tijd."

Config only. ChartHost already passes `dataSource` through. It takes effect once launchpad's lock carries a
nextcloud-vue release with #2680; before that the library ignores the unknown key.
