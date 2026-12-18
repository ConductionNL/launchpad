# Demo seed: the project work package cards read the demo's OpenProject project

## Why
Board LpDepartment ("Team work packages", zuiddrecht and `ds=baarn`) lists four open work packages of the project.
Live the card said "The work packages could not be loaded. Try again later." (compdiff zuiddrecht-baarn
20261206-0822 LpDepartment: structure "meta" only). The seed asked OpenProject for project `havenpark`; the demo's
OpenProject (workspace-demo demos/zuiddrecht/snapshot/openproject/seed.rb) keeps one project, identifier
`zuiddrecht` (the baarn style renames its name, not its identifier), so the request answered 404.

## What changes
- zuiddrecht seed: both `scope: "project"` work package placements (Project Havenpark, Permits team) read project
  `zuiddrecht`.
- Permits team "Team work packages" takes the board's header note "OpenProject · Havenpark", status badge below,
  relative due dates and the list link "Project in OpenProject" (existing options, as Today's card).
- No code change.
