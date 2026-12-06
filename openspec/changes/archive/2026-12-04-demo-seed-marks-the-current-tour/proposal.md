# A demo seed marks the current tour seen for its whole cast

## Why

The Zuiddrecht and Baarn decision movies (workspace-demo run 47236382648) show the cast (marleen.postma, karin.verbeek, ...) the getting-started tour "Je dashboards staan onder Meer" on their first Vandaag. Two causes: the zuiddrecht, frankendesk and voorbeeldzaken seeds write `walkthroughSeenVersion` "2" while `src/manifest.json`'s `walkthrough.version` is 3, and `demo:load` marks only the users a seed lists, while the cast an example set adds to the seed's groups is not listed (coordinator TASK 4 Dec 01:46Z, item 2).

## What changes

- The three seeds say "3".
- `demo:load` marks the tour at the newer of the seed's version and the manifest's, so the next tour bump cannot repeat this, and a seed without a version gets the manifest's.
- It marks every member of the seed's groups too, never the first-run user, and never lowers a version a user has.
