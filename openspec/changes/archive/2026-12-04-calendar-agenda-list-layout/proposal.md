# The agenda can draw ruled two-line rows

## Why
Board kvk/LpStart draws its Agenda card as a list: a 46px time column in the primary colour, the title (15px, medium)
with the location under it (13px, grey), a 1px rule between rows, no day header for a single day and no chip
background. Launchpad's agenda only drew compact chips under a day header (compdiff: content inset 21 vs 81, gap below
the title 18 vs 25).

## What changes
- `content.agendaLayout` on a calendar placement: `list` draws the ruled two-line rows; the second line is the event's
  location, else its calendar's name. Day headers stay when the events span more than one day. Any other value, or
  none, keeps today's compact rows.
- CSS variables with defaults: `--launchpad-agenda-time-width` (46px), `--launchpad-agenda-time-color`
  (`--color-primary-element`), `--launchpad-agenda-rule-color` (`--color-border`).
- `data/demo-seed/kvk-boards.json`, group `kvk-registratie`: the Agenda card sets `agendaLayout: list` and
  `colorByCalendar: false`.

Neutral for every other demo: nothing changes without `agendaLayout: list`.
