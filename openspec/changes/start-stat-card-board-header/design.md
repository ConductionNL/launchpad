# Design
customCss (scoped by the sanitiser to `.launchpad-dashboard[data-dashboard-uuid=...0a]`, `:not(#lp-start-card)` for
weight over library rules): wrapper content padding 20 on cards holding `.cn-kpi-card`; the KPI card block, position
relative, no own padding; the start badge absolute top-left at 36x36 (20px glyph); title padded 46px (36 + 10) with
min-height 36; title text a flex column (source 16, rest 13 muted, separator hidden); body gap 14; value 34/700/1 in
the text colour, unit 14 beside it (gap 8); note 14/500, the error note 600.
