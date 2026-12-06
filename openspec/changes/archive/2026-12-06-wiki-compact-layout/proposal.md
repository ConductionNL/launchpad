# wiki-compact-layout

## Why
Board LpToday (baarn and zuiddrecht) draws the Wiki card compact: favourites as a short list of links with a small star
before each, "Recently viewed" as one-line rows with the date at the end, and "XWiki · <name> knowledge base" in the
card head. Live drew the status list with a star button per row, so the card overflowed (compdiff run 47621764831:
Wiki structure and gapBelowTitle 19 vs 11).

## What changes
- wiki-pages widget: `content.layout: 'compact'` draws the favourites as starred links and the recent pages and search
  results as one-line rows (title, detail at the end). Unset keeps today's status list with star buttons.
- wiki-pages widget: `content.recentTitle` replaces the "Recent" heading (a placement string, translated with the seed).
- zuiddrecht seed, Today Wiki: `layout: 'compact'`, `recentTitle: 'Recently viewed'`, `headerNote:
  'XWiki · Zuiddrecht knowledge base'` (nl strings; the Baarn style renames the municipality).
