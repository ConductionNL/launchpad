# The first-screen widget renderers load while the app starts

## Why

lp-render-speed (Ruben 30 Nov 2026): the Workspace's first board render is the rest of its gap over the Dashboard
floor after the bundle split. A trace of an admin Workspace load showed the renderers of the widgets on the first
screen requested only once the dashboard view had mounted, about 300-400 ms after launchpad-main started evaluating,
in two waves, so the widgets' own data requests started at ~1.3 s.

## What changes

- `main.js` starts the first-screen renderer loads from the dashboard the page carries (`dashboardFirstLoad.active`)
  before the app renders (`preloadFirstLoadRenderers`). The dashboard view's own preload (REQ-WDG-047) stays; a renderer
  that is already loading is not fetched twice.
- nextcloud-vue#2618 (released with the dependency raise in the same PR): the board look's overlay rules no longer
  make `<body>` a `:has()` subject, so DOM inserts during the first render no longer restyle the whole page.

## Measured

Own cloud sandbox (NC 34.0.6, PostgreSQL 16, Redis, `php -S` 8 workers + opcache, 4 vCPU; notifications chunk blocked
for floor and page alike), admin Workspace, 1920x1080. Renderer chunks: one wave starting ~770 ms instead of two
waves from ~930 ms; widget data requests start ~60-70 ms earlier (median of 5). Style recalculation per load (mean of
3 traces) 219 -> 145 ms, elements restyled 7,589 -> 3,796. The full-load delta over the floor stays within noise
(3 interleaved rounds: admin +541 -> +508, pieter +516 -> +562): the load end is set by the widgets' API round trips.
