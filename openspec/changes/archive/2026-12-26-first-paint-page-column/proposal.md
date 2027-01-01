# Proposal: first-paint-page-column

## Why

Found live on 4 Dec (live-launchpad-2, NC 34 + thematiq development): in the kvk and rijkshuisstijl house styles the
loaded start page sits in a 1280px column, centred, with 10px between its cards (thematiq's
`#launchpad-app .launchpad-container { max-width: 1280px }` and the GridStack item margins it redeclares). The
first-paint shell ran the full width with 8px between its frames, so at 1440px the whole page moved 80px sideways
and every card narrowed at hand-over (title x 28 -> 110, e2e first-paint-shell 1440px and
first-paint-subline-and-tiles red in both styles).

## What

- The shell reads two more CSS options a house style may set, defaults unchanged (the same pattern as
  first-paint-ground-and-corners): `--lp-first-paint-column-width` (default the full width) centres the shell's
  region in a column of that width, keeping launchpad's own 20px side inset inside it; `--lp-first-paint-item-margin`
  (default `8px`) is the space each frame keeps around its card, as GridStack's item margin.
- thematiq's kvk and rijkshuisstijl sets declare `1280px` and `10px` next to their existing column rule (separate PR
  in thematiq).

Synced into the living spec as REQ-FPS-014: REQ-FPS-012 and REQ-FPS-013 were taken by later changes while this one waited.
