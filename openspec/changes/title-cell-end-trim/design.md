# Design

The band is the grid item's content box, styled by the theme (thematiq kvk: inset -rise -bleed 0). CSS variables only
inherit downwards, so a value on the title widget cannot reach the grid item's content box. The title therefore writes
`--lp-cell-end-trim` on its closest `.grid-stack-item` on mount and on change, and removes it on unmount or when the
option goes away. A theme uses it as `inset-block-end: var(--lp-cell-end-trim, 0)`.

Values for kvk/LpStart (board band 75 to 338.6, live 58 to 358 with rise 28): thematiq lowers the kvk rise to 11px
(the band starts at the header bar's bottom edge), the trim 19.4px ends it at 338.6, h 263.6. The content box keeps its
top (inset and padding change together); its height shrinks 19.4px so the centred block rises 9.7px; with the 1.2
summary line height (+1.7) and blockOffset -6 the greeting lands at ~134.7 (board 135) and the figures at ~229 (board 229).
