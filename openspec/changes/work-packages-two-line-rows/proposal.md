# A work packages placement can draw two-line rows with relative due dates

## Why
Board LpToday (zuiddrecht, also with `&ds=baarn`) draws "My work packages" as two-line rows: the title with the due
date at the end ("today", "tomorrow" in bold amber, "Fri 27 Nov", "4 Dec"), then the status pill and the project
(compdiff zuiddrecht-baarn 20261206-0013, card "My work packages": structure differs). nextcloud-vue 2.312.0-dev.24
gives CnStatusList the `badgePosition` and `dueFormat` props for it (nextcloud-vue change status-list-badge-below);
launchpad does not pass them yet.

## What changes
- `work-packages` content takes `badgePosition` (`end` default, `below`) and `dueFormat` (`label` default,
  `relative`) and passes them to CnStatusList. Any other value keeps the default, so every existing placement looks
  as today.
- nextcloud-vue lock raised to 2.312.0-dev.24.
- zuiddrecht seed: the Today board's "My work packages" sets `below` and `relative`.

## Impact
Generic option, defaults unchanged. Only the zuiddrecht Today placement sets it.
