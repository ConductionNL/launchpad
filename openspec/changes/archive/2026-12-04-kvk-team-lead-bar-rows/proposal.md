# Proposal: kvk-team-lead-bar-rows

## Why
Board kvk/LpTeamLead draws "Werkvoorraad per medewerker" with rows 48px apart (28px avatar, 7px padding, 6px gap) and
"Doorlooptijd per zaaktype" with rows about 37px apart, both with a 12px straight track, a 56px value column and values
at weight 500 (coordinator fix list from reports/kvk/20261202-1215: "48px rows"). Live the rows sit 42px and about 31px
apart on a 14px rounded track with a content-wide value column at weight 600.

## What changes
Seed data only: the two teamleider chart placements set the bar-list variables of nextcloud-vue #2688
(`chart-bar-list-metrics-vars`) in `styleConfig.cssVars`:
- Werkvoorraad per medewerker: `--cn-chart-bar-list-gap` 20px, `--cn-chart-bar-line-columns` `170px minmax(0, 1fr) 56px`
- Doorlooptijd per zaaktype: `--cn-chart-bar-list-gap` 15px, `--cn-chart-bar-line-columns` `220px minmax(0, 1fr) 56px`
- both: `--cn-chart-bar-track-height` 12px, `--cn-chart-bar-track-radius` 0, `--cn-chart-bar-value-weight` 500

Inert until a nextcloud-vue release containing #2688 reaches launchpad's lock. Other pages and demos are untouched.
