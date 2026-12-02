# Design

## Seeds from the data folder
`seedIds()` globs `data/demo-seed/*.json` and keeps names without a dot. The integrity tests iterate it, so a new seed
file is checked (ids, references, grid, translations) without touching a test.

## Accounts made elsewhere
An OpenRegister example set refuses an account that exists and that it did not create (REQ-EXS-003), so a launchpad
seed must not create the story's accounts. With `"accounts": "existing"` the seed still lists the users and groups it
refers to (so the integrity test can resolve every owner, group and default), but `DemoSeedAccounts::missing()` only
checks them. No profile, membership or password is touched, and no first-run reset is allowed (the test asserts none).
A missing account throws before anything is written, naming every missing `user:` and `group:`.

The order is therefore: the example set, then the seed. The KvK stack lane runs both.

## The kvk seed
- `registratie` (group_shared, `kvk-registratie`, add_only): header, four counters (Dossiq cases in my name, deadlines
  this week, overdue; Pipelinq questions assigned to me), Vandaag eerst, my work queue (object-list on dossiq cases
  assigned to me, by deadline), calendar, quick links, news, work instructions (text), team registratie (people filtered
  on the group).
- `teamleider` (user, `ruud.hofstede`, default for him): the shipped `teamleider` template's placements (G9, #2852),
  with Team vandaag filtered on `kvk-registratie`.
- `kcc` (group_shared, `kvk-kcc`, add_only): the board Dashboard's grid of cards: my questions and new questions
  (object-lists on pipelinq tickets), calendar, news, unread mail and recent files (Nextcloud dashboard widgets).

## Decisions to confirm
- The board's "afspraak balie" counter has no data source (a calendar count); the fourth counter is "over tijd".
- The KCC gets the board Dashboard's card layout as its launchpad start page; the board draws it for a registration
  employee on the Nextcloud dashboard, which launchpad does not configure.
