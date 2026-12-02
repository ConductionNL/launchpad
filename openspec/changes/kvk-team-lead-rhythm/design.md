# Design

The workspace grid has a fixed 68px row pitch (52 + 16), so the board's content-sized cards are matched by row counts
that keep every card's top within 14px of the board (compdiff pairs titled cards within 48px). A card a little taller
than the board's leaves white space at its bottom, which compdiff does not flag; a card that is shorter cuts content.

`firstSentence` cuts at the first `.`, `!` or `?` that follows a non-space, non-punctuation character and is followed by
white space, so "2.3" stays whole. An abbreviation followed by a space ("B.V. ") ends the sentence there; announcement
ledes are prose, and the option is opt-in per placement.

`inlineInset` is content, not a `styleConfig.cssVars` entry: CnWidgetWrapper only applies `--cn-widget-*` variables.
