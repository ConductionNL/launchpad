# Proposal: kvk-workload-display-names

## Summary

The team lead's workload chart on the kvk boards (board kvk/LpTeamLead, "Werkvoorraad per medewerker") drew user ids
(`iris.brouwer`) under the bars: CnChartWidget grouped the cases by `assignee` and printed the raw key. nextcloud-vue
2.282 gives the grouped chart `groupBy.users: true`, which reads each key as a Nextcloud user id and draws the display
name. The kvk demo seed turns it on, and the app's nextcloud-vue is bumped to the release that has it.

## Scope

`data/demo-seed/kvk-boards.json` (one config key) and the nextcloud-vue lock bump. No launchpad code.
