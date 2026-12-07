# The people widget can list the next birthdays

## Why
Board LpToday (zuiddrecht, also with `&ds=baarn`) has a Birthdays card: the three colleagues whose birthday comes
next, soonest first (today, tomorrow, Thursday). The zuiddrecht seed already asks the people source for
`sortBy: "birthday"`, but launchpad does not know that sort: the card lists the first three names of the directory
(compdiff zuiddrecht-baarn 20261205-1910: Anouk, Bram, Daan against the board's Sanne, Kees, Fatima). Nor can the
demo seed give anyone a birthday that stays current.

## What changes
- `GET /api/people` with `sortBy=birthday` lists the people whose birthdate the caller may see, the next birthday
  first (today counts as 0 days), equal days by display name; people without a visible birthdate are left out.
  Paging, filters and `total` work as for the other in-memory sorts.
- The demo seed takes `birthdays: {offsets: {uid: days}, year}` and writes each person's profile birthdate that many
  days from the day the seed loads (year default 1985, only the age).
- zuiddrecht seed: Sanne today, Kees Mulder tomorrow, Fatima Ouali in two days; Kees and Fatima are new demo users
  with their team (`profile.organisation`), Sanne gets hers ("Public services").
