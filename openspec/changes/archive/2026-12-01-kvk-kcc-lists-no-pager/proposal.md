# The kvk KCC page lists show their first page without a pager

## Why
Board kvk/Dashboard draws "Mijn werk" and "Vragen van het KCC" as a few rows with a header link; compdiff flags the
live pager under "Vragen van het KCC" as an extra component.

## What changes
`data/demo-seed/kvk-boards.json`, kcc page: `content.pager: false` on both lists (nextcloud-vue#2632). Data only;
ignored until launchpad's lock carries that release.
