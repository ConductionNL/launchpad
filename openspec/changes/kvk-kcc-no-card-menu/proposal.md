# The kvk KCC page cards without the overflow menu, as the board

## Why
compdiff kvk/Dashboard (kvk-demo#8, job 142570270927): "Mijn werk", "Vragen van het KCC" and "Nieuws van KVK" carry
2 header actions vs the board's 1 (the header link), and the overflow menu button makes their header 4px taller
(titleInsetTop 32 vs 28 on the cards without it, flagged against the board's 29.2).

## What changes
`data/demo-seed/kvk-boards.json`, kcc page: `content.showActions: false` on those three cards (Agenda, Mail and
Recente bestanden already have it). Data only, as launchpad#2918 did for the team lead page.
