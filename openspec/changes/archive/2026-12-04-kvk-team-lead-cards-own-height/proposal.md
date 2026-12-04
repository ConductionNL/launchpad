# kvk team lead: cards keep their own height

## Why
On board kvk/LpTeamLead every card below the band is as tall as its content and the cards of a row are top-aligned:
Werkvoorraad per medewerker 499px, Doorlooptijd per zaaktype 367px, Termijnen in gevaar 473px with all six rows,
Team vandaag 444px, Agenda 394px. Live every card filled its authored grid rows: both charts 524px (Doorlooptijd
stretched by 157px), and Termijnen 456px, which cut off its last row.

## What changes
kvk-boards.json teamleider: `content.sizeToContent: true` on the six cards below the title band (both charts,
Termijnen in gevaar, Team vandaag, Agenda, Nieuws van KVK). Configuration only; it uses the existing generic option
from `cards-own-height` (already used on the kcc page), which also packs the cards under a shorter card upward.
