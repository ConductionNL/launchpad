# Split the workspace bundle

## Why

The Workspace page is over the speed rule (+150 ms over the Dashboard floor):
lp-speed round 4 measured +676 ms (admin) and +720 ms (pieter) on a 4-vCPU
cloud box. The server is 40-60 ms of it; the rest is the browser.
`launchpad-main.js` is 3.6 MB minified, and every launchpad page parses and
compiles it before the first screen can render. A source-map breakdown shows
that a large share of it is code the first screen never runs: the toast
library with the translations of every language, the add-widget and style
editor dialogs, the people and spend-analytics widget forms, and a 60 KB table
of long chunk names.

## What changes

- Toasts (`showError`, `showSuccess`, `showInfo`, `showWarning`) from
  launchpad's own code load `@nextcloud/dialogs` on first use. A build-only
  shim (`src/utils/lazyToasts.js`, applied by webpack to files under `src/`)
  keeps the call sites and the unit tests as they are.
- The add-widget dialog and the widget style editor load when they first
  open; the people and spend-analytics widget forms load with their editor.
- Chunks get short numeric ids in the production build, so the runtime's
  chunk table no longer carries every chunk's full path.

Nothing changes in what a page shows or does. The first toast of a page
waits for one small chunk.

## Measured

Before/after with lp-speed's method on a cloud sandbox, interleaved, same
rounds: see `pixel/launchpad-speed-local-2026-11-29.md` on the state branch
(section "lp-bundle-split").
