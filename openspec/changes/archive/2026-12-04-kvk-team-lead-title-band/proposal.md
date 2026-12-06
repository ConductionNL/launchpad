# Proposal: kvk-team-lead-title-band

## Why
Board kvk/LpTeamLead opens with the date, "Goedemorgen, Ruud" as a 40px heading, a 17px sentence
about the team's work and four figure tiles. The teamleider page used the `header` widget, which
draws a 28px plain greeting (compdiff: title size, colour, subtitle, band). The registratie page
moved to the `title` widget with figures (#2916). Live, three card links also sat in the
overflow menu instead of the header, so with the menu off (#2918) they vanished.

## What changes
Seed data only: the teamleider band becomes the `title` widget (greeting heading, date, a summary
sentence with live counts, the four figures it already had), and the header links of
"Werkvoorraad per medewerker", "Termijnen in gevaar" and "Agenda" get `placement: header`.
