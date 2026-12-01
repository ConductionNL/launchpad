## Why

Board frankendesk-LpToday opens Inês's Today page on a full-width band: date line, "Goedemorgen, Inês", a
sentence with her counts and figure tiles. The seed `frankendesk-boards` placed a half-width header with a
weather and a clock widget beside it instead; compdiff (frankendesk run 46641879833) flags that card for
size, colour, font and insets, and finds the weather and clock extra on live.

## What changes

- `data/demo-seed/frankendesk-boards.json`, dashboard `today`: the header, weather and clock row becomes
  one full-width `title` placement (greeting heading, date, a summary with live counts, two figures:
  cases in my name, deadlines this week). The other placements move down one row.
- `data/demo-seed/frankendesk-boards.nl.json`: the Dutch texts.

Configuration only: no code changes. thematiq#2505 draws the band for the `frankendesk` set.
