# Marked news rows take their colour from a --cn-* variable

## Why
The kvk Dashboard board draws the "Nieuws van KVK" rows with an orange bar. The live card draws them petrol: the seed set
`--announcements-row-mark-color`, but a placement's `styleConfig.cssVars` passes only `--cn-*` names (CnWidgetWrapper
`widgetCssVars`), so the variable never reached the page and the bar fell back to the primary colour.

## What changes
- AnnouncementsWidget reads `--cn-announcements-row-mark-color` first, then the old `--announcements-row-mark-color`
  (still honoured when a parent sets it), then the primary colour. Default unchanged.
- kvk seed: the Dashboard's "Nieuws van KVK" placement sets `--cn-announcements-row-mark-color` to the kvk highlight
  token (orange). Configuration only; no other demo sets it.
