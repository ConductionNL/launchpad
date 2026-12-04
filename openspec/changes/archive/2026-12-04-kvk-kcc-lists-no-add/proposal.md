# The kvk KCC page lists draw no Add button, as the board

## Why
compdiff kvk/Dashboard as sanne.verhoeven (kvk-demo#24 run 46655509692): element button "Toevoegen" extra on live. Board
kvk/Dashboard draws Mijn werk and Vragen van het KCC with only their header link.

## What changes
`data/demo-seed/kvk-boards.json`, kcc page: `content.allowCreate: false` on both object lists, as launchpad#2960 did for
the team lead's deadlines list. Data only.
