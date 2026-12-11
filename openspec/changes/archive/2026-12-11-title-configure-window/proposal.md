# The title's Configure title window, anchored under the title

## Why
Board LpTitleWidget draws "Configure title" as a 360 px window anchored under the title widget (columns 9 to 12, from
row 3), with the subline choice, the greeting switches and Cancel / Apply. Live, Configure opened the shared 640 px
widget settings window "Set up widget: Title", so the compdiff row LpTitleWidget could not pair the two.

Coordinator decision 2026-12-08T16:21:38Z (delegated by Ruben) on the cloud-lptq-lp-done question of 15:40:27Z, item
(5): build the board's anchored 360 px Configure title window, because boards are canon.

## What changes
- REQ-TTL-005: the window is the board's own window, 360 px, under the title with its right edge on the grid's right
  edge, titled "Configure title", ending in Cancel and Apply. Apply writes the choice onto the stored content (other
  keys kept); Cancel and Escape change nothing.
- The title's Configure (widget menu) opens `TitleConfigureWindow`, which holds the existing `TitleWidgetForm`.

## Not in this change
Other widgets keep the shared widget settings window.
