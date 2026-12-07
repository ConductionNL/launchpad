# Design: kvk-recent-files-three

Configuration of the existing `limit` (nextcloud-vue screens-nc-widget-limit) plus the new `showAll: false`, which
drops the "Show all" link a limit adds. Until launchpad's lock carries nextcloud-vue#2715 the card shows three items
and possibly a "Show all" link; the lock bump ships with or before this change.
