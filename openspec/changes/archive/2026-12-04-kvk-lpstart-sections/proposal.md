# The registratie start page carries the sections of its board

## Why

Lane KD2 (1 Dec 2026): the registratie start page of the kvk story (seed `kvk-boards`, board kvk/LpStart) must match
its board. The measurement of 1 Dec 06:30 UTC listed, besides the missing role page itself: "Snel naar" absent (board:
eight shortcut tiles), news "Geen aankondigingen" (board: three news items), and werkinstructies absent (board: four
instructions with their line).

## What changes

Data only, in `data/demo-seed/kvk-boards.json` (and its English strings):

- "Snel naar": a `section-heading` on the ground (as on the board) and the board's eight shortcuts in two `links`
  widgets of four columns side by side (`linkLayout: card`, no titles), so the eight sit in one row; the links widget
  takes at most 6 columns.
- "Vandaag eerst", "Mijn werkvoorraad" and "Agenda" take 4/4/4 columns instead of 5/4/3: the board's 1.2/1/1 is closer
  to equal thirds on a 12-column grid (widths 441/367/367 px on the board against 395 each, instead of 497/395/292).
- "Nieuws van KVK": an `announcements` widget instead of a news widget with no feed, and three seeded announcements for
  `kvk-registratie` (Handelsregister, IT, Facilitair), published 0, 1 and 3 days back.
- "Werkinstructies": the board's four instructions, each with its line.
- The team strip is titled "Team registratie Utrecht".

No PHP or JS changes; nothing names the story outside its data files.
