# kvk registratie top blocks keep their own height

## Why
Board kvk/LpStart draws Vandaag eerst, Mijn werkvoorraad and Agenda at their content's height (420, 324 and 321px),
top aligned. Live, all three stretch to the same 388px from their authored six rows, and "Snel naar" sits at y 809
instead of 826.

## What changes
KvK config only: in the kvk-boards seed the three top blocks of the registratie page set `content.sizeToContent: true`,
and the "Snel naar" heading sets `content.clear: true`, so it starts below the tallest of them. Both options already
exist (cards-own-height, dashboard-row-clears) and the team lead and KCC pages use them. No code change.
