# The kvk KCC page shared with the registratie colleague the board shows

## Why
Board kvk/Dashboard draws Sanne Verhoeven's day ("Goedemorgen, Sanne", Mijn werk = her cases, "Esmée Vos wacht op jou"),
and its lists filter on the viewer (`@me`). kvk-demo measures each board as the user it shows, so it must open the KCC page
as sanne.verhoeven. The page was a group page of kvk-kcc only, so Sanne could not open it and the measurement fell back to
her own start page (kvk/LpStart), the same page as another board.

## What changes
`data/demo-seed/kvk-boards.json`, kcc page: a personal page of esmee.vos (full), shared with group kvk-kcc (add_only, as
before) and with sanne.verhoeven (view_only). Still the start page of esmee.vos and bas.wolters. Data only; Sanne keeps
"Vandaag" as her start page and reaches the KCC page at `/apps/launchpad/demo-kcc`.
