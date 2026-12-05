# Proposal: announcement-card-category-in-meta

## Why
Board frankendesk/LpToday draws its news cards without a category chip: the category opens the meta line under the
lede ("Communicatie · 25 november"). The announcements widget puts the category in a chip above the title, so the
card's first row is a 12px chip 10px further in than the board's headline (compdiff Nieuws van het bureau:
firstRowInsetLeft 31 vs 21, gapBelowTitle 25.7 vs 22).

## What changes
- AnnouncementsWidget `content.cardCategory`: `"chip"` (default, today's behaviour) or `"meta"`. With `"meta"` a card
  draws no category chip (inline or on the picture band) and its meta line reads "category · day[ · author]"; the meta
  line then also shows under a card with a picture band.
- frankendesk-boards seed: the Today dashboard's "News from the office" placement sets `cardCategory: "meta"` and
  `cardMetaAuthor: false`, as the board.
Other seeds and demos are untouched (the option defaults to the chip).
