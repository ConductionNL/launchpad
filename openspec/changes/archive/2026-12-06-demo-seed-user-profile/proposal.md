# A seed user can carry profile fields (role, organisation, headline)

## Why
Board LpToday (zuiddrecht, also with `&ds=baarn`) lists each new colleague with their role and team under the name
("Permits adviser · Permits team"). The people widget already shows a person's Nextcloud profile role and
organisation, but the demo seed cannot write them, so the live card shows names only (compdiff zuiddrecht-baarn
20261205-1910: New colleagues structure "pill title" against the board's "title / meta", rows 65 vs 71px).

## What changes
A seed user may carry `profile: {role, organisation, headline}`. Each value is a text or a map of texts by language
(the run's `--lang`, else English, else the first). `demo:load` writes them to the account's profile fields, keeping
each field's visibility, and writes nothing when they already hold the value. A seed without `profile` changes
nothing. The zuiddrecht seed gives Yasmina, Thomas and Lotte the board's role and team, and orders their start dates
as the board lists them (Yasmina, Thomas, Lotte).
