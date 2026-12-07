# A work packages placement chooses its row layout and due date wording

## Why
Board LpToday (zuiddrecht, also with `&ds=baarn`) draws "My work packages" rows on two lines: the title with the due
date at the end ("today", "tomorrow", a weekday), the status pill under the title before the project. Launchpad drew
one line with the pill at the end and "Due <date>". nextcloud-vue 2.312.0-dev.24 gives CnStatusList the opt-in props
`badgePosition` and `dueFormat` (nextcloud-vue#3054); the widget did not pass them.

## What changes
- `work-packages` content takes `badgePosition` (`end` default | `below`) and `dueFormat` (`label` default |
  `relative`) and hands them to CnStatusList. Any other value keeps the default, so every existing placement looks as
  today.
- Lock bump to `@conduction/nextcloud-vue` 2.312.0-dev.24.
- zuiddrecht seed: Pieter's Today "My work packages" sets `badgePosition` "below" and `dueFormat` "relative".

## Impact
Generic option, default unchanged. Only the zuiddrecht seed (and so the Baarn style on it) sets it.
