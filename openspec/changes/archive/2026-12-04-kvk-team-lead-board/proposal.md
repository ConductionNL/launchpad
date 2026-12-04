# The team lead start page of the kvk story follows its board

## Why

Ruben (1 Dec 2026, lane KD3): the team lead's start page of the kvk story must match board kvk/LpTeamLead
(design-system `screens-src/kvk/LpTeamLead.dc.html`). The page seeded by `kvk-boards` (#2876) has the right widgets but
not the board's arrangement: the deadlines table is two thirds wide beside the team, agenda and news share a row of two,
and the figures and titles say other things than the board.

## What changes

Data only, in `data/demo-seed/kvk-boards.json` (+ `.en.json`), dashboard `teamleider`:

- Figures row with the board's labels: open zaken, dagen doorlooptijd, termijnen deze week (warning), over tijd (error).
- Werkvoorraad per medewerker gets the board's link "Herverdelen in Dossiq"; both bar lists get the board's footnotes.
- Termijnen in gevaar spans the full width, column "Onderneming", link "Open in Dossiq".
- Team vandaag, Agenda and Nieuws van KVK share the last row, a third each, as on the board.

Generic: no code changes. The shipped `teamleider` template and every other seed are unchanged, so Zuiddrecht and the
other stories render as before.

## Not in this change

- The board's greeting band carries the figures inside it; that needs a header option (lane KD2 builds it for LpStart).
- The figures "wacht op ondernemer" and "afspraken balie vandaag" and the column "KVK-nummer" have no data source a
  widget can read yet (the waiting party is on Dossiq's term instance, not on the case).
- The lead-time figure reads `summary.avgDays` (calendar days); the board shows working days.
