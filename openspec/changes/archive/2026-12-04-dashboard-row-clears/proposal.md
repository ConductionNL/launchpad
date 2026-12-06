# Proposal: dashboard-row-clears

## Why
On a dashboard whose cards keep their content's height (`content.sizeToContent`), the grid packs cards upward in view mode, so each column flows on its own: a card of the second row starts right under the card above it, not level with its row. Boards draw rows of cards: every card of a row starts at the same top, the next row below the tallest card of the one above (kvk Dashboard, compdiff reports/kvk/20261202-2158, coordinator fix list).

nextcloud-vue's CnDashboardGrid already has this as a layout item key, `clear: true` (`planClearRows`, change dashboard-clear-row). Launchpad does not hand it over.

## What changes
- Generic: in view mode a placement with `content.clear: true` reaches the grid as a layout item with `clear: true`. Edit mode hands placements over unchanged, as for `sizeToContent`. A dashboard without the key renders as before (Zuiddrecht, La Frankendesk and the shipped templates set none).
- Configuration: the three second-row placements of the kvk `kcc` page (Nieuws van KVK, Mail, Recente bestanden) set `content.clear: true`.
