# compdiff rows for launchpad's boards

`zuiddrecht.tsv` lists the launchpad boards of identity.conduction.nl/screens (design-system
`preview/screens/boards/Lp*.html`) with the route and steps that bring a live Nextcloud into each board's state, for
design-system's `scripts/screens/compdiff/runall.sh`. `zuiddrecht.env` names the accounts it logs in with.

## The stack it expects

- Nextcloud 34 on PostgreSQL or MariaDB, OpenRegister main, launchpad development, thematiq development.
- `occ launchpad:demo:load --seed zuiddrecht-boards --retire-showcases --password='Zuiddrecht-demo-2026!'`, every
  account's language set to `en`, and `occ thematiq:theme:set zuiddrecht --sync-core` (the boards' own house style).
- `LpKiosk` names `KIOSKTOKEN`: replace it with the seeded playlist's token
  (`select token from oc_launchpad_kiosk_playlists`) before the run.
- The edit-mode rows pass `--read-post /apps/launchpad/api/dashboards/*/lock|/apps/launchpad/api/dashboards/*/presence`:
  entering edit mode sends a presence beat (and, on a shared dashboard, takes the editing lock) with a POST; refused,
  the page answers "You cannot edit this dashboard."

## Run

```sh
set -a; . tests/compdiff/zuiddrecht.env; set +a
sed "s/KIOSKTOKEN/<token>/" tests/compdiff/zuiddrecht.tsv > /tmp/lp.tsv
<design-system>/scripts/screens/compdiff/runall.sh /tmp/lp-run /tmp/lp.tsv
node <design-system>/scripts/screens/compdiff/gate.mjs /tmp/lp-run
```

The `LpDemo*` boards draw the bundled showcases; measure them after
`occ launchpad:demo-showcases:install <id>` (they are visible to everyone, so they change the first-visit board
`LpFirstTime`). `LpLoading`, `LpLoadingFailed` and `LpLoadingPartial` draw transient states and have no row.
