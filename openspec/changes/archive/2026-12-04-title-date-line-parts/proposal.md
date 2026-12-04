# Proposal: title-date-line-parts

## Why
A role start page with the greeting as its heading writes only the date above it. Board kvk/LpTeamLead
writes "maandag 30 november 2026 · team registratie Utrecht · week 49": the date, who the page is for
and the week. LpStart writes "maandag 30 november 2026 · kantoor Utrecht". The title widget has no way
to say either. The board's figure tiles also carry a second line ("klok staat stil"); the stat widget
draws one (`note`) but the title did not translate it.

## What changes
- `title` content `dateLineContext` (text, translatable) and `dateLineWeek` (boolean): with the date
  on, they follow it on the date line, joined by " · ". Both are off by default, so every existing
  title draws as before (Zuiddrecht, La Frankendesk and the other kvk pages are unchanged).
- `figures[].note` and `dateLineContext` are translatable on the `title` widget (registry and
  `lib/widget-text-paths.json`).
- Seed (kvk teamleider): the date line names the team and the week; the four figures follow the
  board (open zaken, werkdagen doorlooptijd, termijnen deze week, wacht op ondernemer) with their
  second lines. "Wacht op ondernemer" counts paused deadline instances.
