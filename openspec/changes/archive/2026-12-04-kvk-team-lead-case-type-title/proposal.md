# kvk team lead: case type as the Zaak title

## Why
On board kvk/LpTeamLead the Zaak column of "Termijnen in gevaar" names the kind of work in bold
("Deponering jaarrekening 2025", "UBO-opgave") with the case number muted under it; the company has its own
Onderneming column. Live the cell showed the seeded case title, which carries the company
("Kwakkel Advies B.V., boekjaar 2025"). The case titles stay as seeded: the case pages' headings use them (NOTE KH).

## What changes
kvk-boards.json teamleider "Termijnen in gevaar": `content.extend: ["caseType"]` and the Zaak column
`firstOf: ["caseType.title", "title"]`, so the cell reads the case type's title and falls back to the case title.
Generic CnObjectListWidget / CnDataTable options already in nextcloud-vue 2.294.1. Configuration only.
