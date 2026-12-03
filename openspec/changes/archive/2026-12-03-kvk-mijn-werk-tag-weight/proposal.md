# kvk-mijn-werk-tag-weight

## Why
Board kvk/Dashboard draws the case-type tags in "Mijn werk" at weight 500; live they render at 600, set by
nextcloud-vue's board tag rule (look-board.css). compdiff flags the three pills as medium.

## What changes
The kvk-boards seed sets `--cn-board-tag-font-weight: 500` on the "Mijn werk" placement's styleConfig.cssVars. The
option comes from nextcloud-vue#2709 (default 600), so it is config only and no other demo changes.
