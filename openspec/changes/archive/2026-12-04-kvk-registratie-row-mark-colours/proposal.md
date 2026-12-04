# kvk registratie work queue marks take the board's red and orange

## Why
Board kvk/LpStart draws the "Mijn werkvoorraad" row marks in KVK red rgb(188, 63, 56) for overdue and KVK orange
rgb(245, 102, 0) for due within a week. Live draws the theme's --color-error rgb(215, 13, 13) and --color-warning
text tone rgb(166, 86, 0). The kvk Dashboard work queue already sets the two row mark variables to the KVK tokens.

## What changes
KvK config only: in the kvk-boards seed the registratie page's "Mijn werkvoorraad" placement sets
`--cn-row-mark-overdue` and `--cn-row-mark-soon` in its styleConfig.cssVars to the same KVK tokens as the Dashboard.
No code change; other demos are untouched.
