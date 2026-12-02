# A demo seed is a file in data/demo-seed, and may stand on accounts another installer made

## Why

Ruben (30 Nov 2026, lane KD part B): the start pages of a demo story (registration staff, a team lead, a customer
contact centre) must be there at container start, matching the story's boards, assigned per group. A story's people
and groups come from an OpenRegister example set, which refuses to install over accounts it did not create. Launchpad's
seeds create their own accounts, and a new seed means a new id in `DemoSeedService::SEED_IDS`, so every story would put
its name in the code.

## What changes

- `DemoSeedService::seedIds()` lists the seeds: every `data/demo-seed/<id>.json` (a `<id>.<lang>.json` is a
  translation). `SEED_IDS` goes; `DEFAULT_SEED_ID` keeps `occ launchpad:demo:load` loading the same seed by default.
- A seed with `"accounts": "existing"` names the users and groups it uses but never creates or changes one: the load
  checks they exist and refuses, writing nothing, while one is missing. Its group dashboards, own dashboards and
  defaults are written as for any seed.
- A first seed on existing accounts ships as data: `data/demo-seed/kvk-boards.json` (+ `.en.json`), three start pages of
  the kvk example set: a group dashboard for team registratie (board LpStart), the team lead's own start page from the
  shipped `teamleider` template (board LpTeamLead), and a group dashboard for the KCC (board Dashboard). Loaded with
  `occ launchpad:demo:load --seed kvk-boards` after `occ openregister:example-set:install kvk`.

Generic: nothing in PHP or JS names a story; the story is a data file.
