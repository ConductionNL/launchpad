# Design

- The fix lives next to the board-look card padding in `src/styles/workspace.css` with a higher specificity
  (`.launchpad-widget--ground:not(.launchpad-widget--editing)` added), not as `!important`.
- Only the inline padding is removed; the 12px at the foot stays, as the widget's grid cell height decides the foot.
- The chip's `line-height: normal` matches the boards' `.k-chip` (no line height set, 13px Roboto, 3px padding).
