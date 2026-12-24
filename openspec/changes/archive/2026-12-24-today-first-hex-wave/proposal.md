# today-first-hex-wave

## Why
Ruben approved the animated hex grid as one shared element (lane LOGIN-HEXWAVE, design-system#1553):
the sign-in page and launchpad's Today-first welcome banner, board `conduction/LpTodayAnimated`.
The grid is nextcloud-vue's `CnHexWaveBackground` (nextcloud-vue#3600); launchpad only places it.

## What changes
- The Today-first widget's content takes `hexWave: true`: the heartbeat hex grid runs behind the whole
  banner instead of the static mesh, with its origin cell leading the greeting (62px, mid-height; 50px, 54px
  on a narrow screen) and the greeting moved clear of it.
- `hexWaveEmblem` puts an image in the origin cell: an app path or an https address, else none.
- Off by default; reduced motion and a hidden tab are handled by the component.
