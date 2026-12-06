# wiki-compact-search-field

## Why
Board LpToday (baarn and zuiddrecht) draws the Wiki search field as a 36px field with a magnifier before the
placeholder "Search the wiki" and a visually hidden label. Live drew Nextcloud's labelled text field: the label shows as
bold text inside a taller field with a heavy border and no magnifier (compdiff run 47625483547, Wiki card).

## What changes
- wiki-pages widget: with `content.layout: 'compact'` the search field is a plain search input with a magnifier, the
  placeholder "Search the wiki" and a visually hidden label (REQ-WIKI-006). Height and font size follow
  `--wiki-pages-search-height` (36px) and `--wiki-pages-search-font-size` (14px); colours and radius come from
  Nextcloud's theme variables, so a token set squares or recolours it.
- Without the layout option the widget keeps Nextcloud's labelled text field.

## Impact
Only placements with `layout: 'compact'` change (today: the zuiddrecht seed's Today Wiki, so zuiddrecht and baarn
styles). No API or seed change.
