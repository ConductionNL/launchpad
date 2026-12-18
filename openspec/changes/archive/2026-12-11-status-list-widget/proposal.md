# A status-list widget for LpManagement's Compliance and Security and access cards

## Why
Board LpManagement draws Compliance and Security and access as status lists: rows with a label, a muted line under it
and the value in a coloured pill (and a link under the Security rows). The zuiddrecht-boards seed placed `status-report`
there, a dated report on a body of work, which shows "Choose the register and schema..." and pairs with nothing on the
board. The spec those cards came from (launchpad-enterprise-security-access) is marked never built.

Coordinator decision 2026-12-08T16:21:38Z (delegated by Ruben) on the cloud-lptq-lp-done question of 15:40:27Z, item
(3): a small new change for a static status-list widget (rows, sub-line, coloured pill), seeded; ESA stays unbuilt.

## What changes
- New widget type `status-list` (REQ-STL-001, REQ-STL-002): renderer, settings form, registry entry, widget-types and
  widget-text-paths lists, sample content for the picker's miniature.
- Seed: the management dashboard's Compliance and Security and access cards are status lists with the board's rows
  (English source, Dutch strings).

## Not in this change
Live figures from a register or from Nextcloud's user management (ESA) stay unbuilt; the rows are written by the owner.
