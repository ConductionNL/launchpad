# The registratie start page carries the sections of its board

## Why

Lane KD2 (1 Dec 2026): the registratie start page of the kvk story (seed `kvk-boards`, board kvk/LpStart) must match
its board. The measurement of 1 Dec 06:30 UTC listed, besides the missing role page itself: "Snel naar" absent (board:
eight shortcut tiles), news "Geen aankondigingen" (board: three news items), and werkinstructies absent (board: four
instructions with their line).

## What changes

Data only, in `data/demo-seed/kvk-boards.json` (and its English strings):

- "Snel naar": the board's eight shortcuts in one `links` widget, `linkLayout: card`, `columns: 8`, without a section
  title (the widget's own title is the heading, as on the board).
- "Nieuws van KVK": an `announcements` widget instead of a news widget with no feed, and three seeded announcements for
  `kvk-registratie` (Handelsregister, IT, Facilitair), published 0, 1 and 3 days back.
- "Werkinstructies": the board's four instructions, each with its line.
- The team strip is titled "Team registratie Utrecht".

No PHP or JS changes; nothing names the story outside its data files. The links widget clamps `columns` to 6 today; a
separate nextcloud-vue change lets it take 8, and until an app has that release the tiles wrap into two rows.
