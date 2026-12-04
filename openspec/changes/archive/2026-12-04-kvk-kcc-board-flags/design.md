# Design
`lookStyle()` already writes `background-color` inline on `.launchpad-container`; it now writes the same value as
`--launchpad-look-background`. An inline custom property costs nothing where unused, so Zuiddrecht, La Frankendesk and
every dashboard without a look are unchanged. The bleed itself lives in the theme set that narrows the column
(thematiq `css/token-overrides/kvk.css`), not in launchpad, so other sets keep their own ground.
