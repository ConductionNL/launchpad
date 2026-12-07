# kvk team lead: Termijn as a status line

## Why
On board kvk/LpTeamLead the Termijn column of "Termijnen in gevaar" reads as a status line: an 8px dot in the tone
colour, then "22 dagen te laat", "vandaag" or the date with the month written out ("3 december"). Live it read
"nog 3 dagen" without a dot.

## What changes
kvk-boards.json teamleider "Termijnen in gevaar", Termijn column: `widgetProps.marker: "dot"` and `upcomingLabel`
`{ one: "{longdate}", other: "{longdate}" }`. Configuration only; it uses nextcloud-vue #2684 and is inert until a
release containing it reaches the lock.
