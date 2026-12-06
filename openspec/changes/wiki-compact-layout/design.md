# Design
Both options are generic and opt-in; the default rendering is unchanged for every other placement. The compact rows are
plain lists in the widget (no new nextcloud-vue component), sized by `--wiki-pages-link-height` (29px),
`--wiki-pages-row-height` (37px) and `--wiki-pages-link-gap` (6px) so a token set can tune them. The compact layout has no
favourite toggle: it is for read-mostly cards; the search still finds pages. While a list loads the status list's bones
still show. The heading is placement content rather than a new app string, so no locale loses parity.
