# Proposal: kvk-team-lead-termijnen-columns

## Why
Coordinator fix list kvk 20261202-2158 for board kvk/LpTeamLead: the "Termijnen in gevaar" table splits its width
evenly (about 203px a column), so case types and company names are cut off, where the board gives Zaak about 240px and
Onderneming about 320px. "Doorlooptijd per zaaktype" misses its grey note right of the title.

## What changes
Configuration only, existing generic options (data/demo-seed/kvk-boards.json, teamleider dashboard):
- Termijnen in gevaar: column `width` Zaak 240px, Onderneming 320px, KVK-nummer 120px, Termijn 180px,
  Behandelaar 170px; Actie takes the rest (board column starts 127/367/691/811/991/1161).
- Doorlooptijd per zaaktype: `content.headerNote` "werkdagen, afgesloten in de afgelopen maand" (REQ-WDG-057). The
  board says "in november" on 30 November; the endpoint measures the last month, so the note says that.

No code changes; Zuiddrecht, La Frankendesk and the other kvk pages are untouched.
