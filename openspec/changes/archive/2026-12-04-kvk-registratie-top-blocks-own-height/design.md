# Design
`sizeToContent` makes the grid size each card to its content and, on a page that has one, packs the cards under it
upward (size-to-content-cards-pack-up). Packing alone could pull the full-width "Snel naar" row up to whichever column
GridStack settles on, so the heading also sets `clear`, which starts it below every card of the earlier rows, as the
KCC page's second row does.
