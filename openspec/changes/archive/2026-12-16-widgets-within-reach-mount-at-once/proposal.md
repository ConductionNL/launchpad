# Proposal: widgets-within-reach-mount-at-once

## Why

A widget below the first screen mounts when LazyMount's IntersectionObserver
reports it within one viewport height of the visible area (REQ-WDG-044). For
a widget that is already within that reach when the page opens, the
observer's first report only comes after the board's first render, so its
renderer, and then its source read, start ~250-400 ms after the first
screen's. On a board with widgets just below the fold (Zuiddrecht Permits
team: calendar and people at grid row 20) those late reads end the page:
838/812/802 ms against a Nextcloud floor of ~425-454 ms on the reference
stack.

## What

A widget whose top row starts within two screen heights of the top of the
workspace (the first screen plus LazyMount's one-viewport reach) mounts in
the dashboard's first render, and its renderer starts loading as soon as the
placements are known, exactly as a first-screen widget does (REQ-WDG-047).
Widgets further down keep waiting for the observer, the settle timer or a
print (REQ-WDG-044 unchanged).
