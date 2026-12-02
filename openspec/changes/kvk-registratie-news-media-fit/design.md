# Design

The variable carries the `--cn-` prefix because CnWidgetWrapper drops every other name from `styleConfig.cssVars`;
the card is launchpad's, but the placement is the only per-page knob. `sizeToContent` (existing, cards-own-height)
lets the strip be 76px, which no whole number of 68px rows gives; on the same row the news and instruction cards then
share the taller height (dashboard-row-same-height). The greeting is 13.7px low because the band is 18px taller than
the board's: `blockOffset` -26 (was -12) moves the centred block 14px further up. The next compdiff run confirms it.
