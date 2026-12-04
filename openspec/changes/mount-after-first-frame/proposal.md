# Proposal: mount-after-first-frame

## Why

`src/main.js` mounted the workspace inside its deferred script. The mount is
the page's longest task (~230 ms warm on the reference stack), and a deferred
script holds `DOMContentLoaded`: core's scripts after it (notifications,
user status, unified search), their first reads and, often, the browser's
first frame all waited for it. The first-paint shell (REQ-FPS-001) then
painted either before or after that task (244-424 ms on the same board), and
the page's last reads (core's notifications poll, the attention batch) left
~90 ms late.

## What

The workspace mounts in a task after the browser's next animation frame
(`mountAfterFirstFrame` in `src/utils/firstPaintHandover.js`): the shell is
drawn and core's scripts start first, then the app mounts. A hidden tab, or a
browser without `requestAnimationFrame`, mounts at once; a frame that does not
come within one second mounts anyway. Everything else in the boot
(`preloadFirstLoadRenderers`, `probeFirstLoadSources`, carried reads) still
starts while `main.js` evaluates, so the first-screen reads keep their head
start.

A widget below the fold is no longer swept into the boot: it waits for the
settled page like the design says (first-viewport-widgets), e.g. the People
widget at y 1237 on a KvK board.
