# Proposal: Start "My work" cards in the board's layout

## Why
Board LpStart draws each "My work" card as: a 36px icon tile with the app name (16 bold) and what it holds (13, muted)
beside it, then the count (34/700) with its unit beside it, then a note, 20px padding and 14px between the rows.
The seeded cards (launchpad#3600) show a glyph + plain label, the unit on a line of its own and no padding on top;
compdiff flags all four (header row absent, label inset 47 vs 67, minimum inset 47 vs 21).

## What changes
Seed only (zuiddrecht-boards, Pieter's Start dashboard): the four stat placements take `iconPlacement: "start"`,
`layout: "horizontal"` and a "<app> · <what>" label (Dutch strings in the .nl.json); the dashboard's customCss draws
the board metrics, scoped to that dashboard. No PHP/JS change; other dashboards and demos are untouched.
The name stacks under the app once nextcloud-vue#3085 (label parts in spans) is in the lock; before that the
"· Cases" part shows on the second line.
