# Zuiddrecht College has start pages for its teacher, mentor, pupil and administration

## Why

Ruben (2 Dec 2026, WORKSPACE TYPES): workspace-demo gets an `education` setup, Zuiddrecht College in house style
`vaartveld`. Its data comes from learniq's example set `vo` (Zuiddrecht College, staff, pupils, classes, timetable,
assignments) and the portal it provisions in portaliq. Launchpad had no start pages for it: every school account
landed on the default template, with no school news and nothing from learniq.

## What changes

- Data only: a new seed `data/demo-seed/zuiddrecht-college-boards.json` (Dutch, primary) with
  `zuiddrecht-college-boards.en.json` (English). `"accounts": "existing"`: it uses the accounts and groups learniq's
  `vo` load creates and never creates or changes one.
- Four start pages, each the chosen start dashboard (`defaultFor`) of one person of the set:
  - **docent**: a group page for `instructors` (board vaartveld/LpStart), the chosen start of every teacher account the set makes;
  - **mentor**: Pieter Jansen's own page (Dutch teacher, mentor of 3HV-B, the teacher of the set's story), the
    LpStart page plus his mentor class signals and booked mentor talks;
  - **leerling**: Fenna de Jong's own page (3HV-A): her hand-ins and tests, her timetable, the portal;
  - **administratie**: Hatice Kamilleveld's own page (pupil administration): leave requests to decide, waiting list.
- Four school news items (Van de school) by people of the set; three for teachers, one for everyone.
- Figures, attention rows and lists read learniq's register with the generic widget sources; `@me` is the signed-in
  user, whom the set's records name by Nextcloud user id.

No PHP or JS changes; nothing names the school outside its data file. The administration account comes with
learniq's `vo` portal declaration (learniq PR, same lane).
