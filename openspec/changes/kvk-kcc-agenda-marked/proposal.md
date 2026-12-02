# The kvk KCC Agenda as a marked list

## Why
compdiff kvk/Dashboard (local measure 20261202-0756): card "Agenda" content.firstRowInsetLeft 23 on the board, 81 live.
The board draws each event as the work list beside it: a bar at the row's start, the start time opening the bold title,
the place below. The `start` layout puts the time in its own 48px column.

## What changes
- kvk-boards.json, KCC page Agenda: `agendaLayout: "marked"` (nextcloud-vue calendar-agenda-marked-layout, #2660),
  replacing `"start"`.
- package.json / lock: @conduction/nextcloud-vue to the release that carries #2660.
