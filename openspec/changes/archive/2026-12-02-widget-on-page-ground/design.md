# Design

## Decisions
- `surface` lives in `styleConfig` (the placement's look blob, already persisted and paired) rather than a new column.
- The ground widget passes `borderless` + `flush` to CnWidgetWrapper; launchpad zeroes the header's inline padding
  so the title starts at the column edge. Edit mode keeps the padding for the drag grip.
- Cards use only Nextcloud variables (border, main background, primary-element-light); the accent is a launchpad
  property a theme can set.
