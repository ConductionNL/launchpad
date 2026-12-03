# Proposal: kvk-recent-files-three

## Why
Board kvk/Dashboard "Recente bestanden" lists three files (Inschrijfformulier Bakkerij De Gouden Korst.pdf,
Werkinstructie inschrijven eenmanszaak 4.1, Bestuursbesluit Stichting Buurtkracht Oost.pdf) under the card's
"Bestanden" header link. Live the recommendations widget listed all seven of Sanne's recent entries.
Coordinator fix list kvk 20261203-0634.

## What changes
kvk-boards seed only (configuration): the Recente bestanden widget gets `limit: 3` and `showAll: false`
(nextcloud-vue CnNcWidgetWidget `content.showAll`, ConductionNL/nextcloud-vue#2715). The seed already dates the
board's three newest, so the limit keeps exactly them; the header link stays the only link to the rest.
