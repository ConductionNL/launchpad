# kvk Dashboard Mijn werk: a case waiting on the company has a grey row mark

## Why
Board kvk/Dashboard draws "Wijziging handelsnaam, Klusbedrijf Tim Bos · wacht op ondernemer" with a grey bar; live the
row took its deadline colour, because the row mark read only the date.

## What changes
The kvk Dashboard "Mijn werk" placement adds nextcloud-vue's generic `rowMark.mutedWhen` (nextcloud-vue#2771):
`{ "field": "pauseWaitingOn", "op": "notEmpty" }`. Configuration only; no code. Inert until the lock holds a
nextcloud-vue `-dev` release with #2771 (an unknown key is ignored).
