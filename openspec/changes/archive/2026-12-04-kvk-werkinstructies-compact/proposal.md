# kvk registratie Werkinstructies as compact cards with dark titles

## Why
Board kvk/LpStart draws the four Werkinstructies as ~78px cards with dark titles. Live they are ~89px with blue titles
(the theme colours links) and the fourth card is cut off (coordinator fix list: all four cards at full height, dark
titles).

## What changes
Configuration only: the registratie "Werkinstructies" placement sets `--cn-links-widget-text-card-line-height: normal`
and `--cn-links-widget-text-card-label-color: var(--color-main-text)`, CSS variables of nextcloud-vue CnLinksWidget
(nextcloud-vue #2671). They apply once launchpad's lock carries a release with #2671; until then they are ignored.
