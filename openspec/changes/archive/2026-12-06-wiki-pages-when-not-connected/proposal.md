# A wiki placement can show pages while no wiki is connected

## Why
Board LpToday (Baarn style) draws the Wiki card with a search field, three favourite pages and three recently viewed
pages. A demo without an XWiki source shows only "The wiki is not connected yet", one line in an empty card.
Other cards already show a configured example value while their source is absent (the stat card's `staticValue`).

## What changes
- `wiki-pages` widget: `content.pagesWhenNotConnected` (`{ favourites, recent }`, each a list of
  `{ title, url?, meta? }`) are the pages the placement shows while OpenRegister answers that no wiki is connected,
  with the search field, in place of the "not connected" line. Unset or empty keeps today's line. A connected wiki
  always shows its own pages. Generic: any placement can use it.
- zuiddrecht seed: the Today dashboard's Wiki sets the board's favourites and recently viewed pages (Dutch strings
  in the nl file).

## Impact
launchpad only. Default behaviour unchanged.
