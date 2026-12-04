# The assigned-cases widget can leave out its status counts and its all-cases link

## Why
Board frankendesk LpToday draws "Mijn zaken" as the four cases only: no row of counts per status above them and no
"Alle n open zaken" link under them (the card's header carries "Alle zaken"). compdiff 20261204-0957 (workspace-demo
run 47307481589) flags the card's structure: the live card leads with eleven status chips and counts and ends in the
link, which also pushes the fourth case out of the card.

## What changes
Generic widget content keys with today's behaviour as default:
- `showCounts` (default `true`): `false` passes no counts to `CnStatusList`;
- `showAllLink` (default `true`): `false` leaves out the "All n open cases" link.
The widget form keeps keys it does not edit. The `frankendesk-boards` seed sets both to `false` on Inês's "My cases";
no other seed changes.
