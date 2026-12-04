# kvk team lead: case title as plain bold text

## Why
On board kvk/LpTeamLead the Zaak column of "Termijnen in gevaar" shows the case title in bold main-colour text
without an underline, with the case number muted under it. Live the title was an underlined link.

## What changes
kvk-boards.json teamleider "Termijnen in gevaar": `content.rowTitle: "plain"`, the generic object-list option the
registratie and kcc lists already use. The row stays clickable. Configuration only.
