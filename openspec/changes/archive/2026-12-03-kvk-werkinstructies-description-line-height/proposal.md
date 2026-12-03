# kvk Werkinstructies descriptions on the board's line height

## Why
Board kvk/LpStart draws the Werkinstructies cards 79-80px high with the description on a ~15px line; live they are
86.4px because the text-card description keeps nextcloud-vue's own line-height 1.4. nextcloud-vue #2744 added
`--cn-links-widget-text-card-description-line-height` (default 1.4, today's look) for exactly this.

## What changes
KvK config only: the kvk-boards seed's registratie "Werkinstructies" placement sets
`--cn-links-widget-text-card-description-line-height: normal`. Inert until launchpad's lock carries a nextcloud-vue
release with #2744; neutral for every other set. No code change.
