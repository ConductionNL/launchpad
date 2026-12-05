# Tasks: absent-widget-asks-no-items

- [x] 1. `widgetBridge.setWidgetMetadata(widgets, { complete })` records whether the catalogue is complete; `getWidget` answers an id outside a complete catalogue with `{ id, itemApiVersions: [] }` (`absentWidget`).
- [x] 2. `main.js` hands the initial-state catalogue to the bridge before mount, complete when `allowedWidgets` is null; the widget store passes the same flag.
- [x] 3. Unit tests: complete catalogue, allow-list, empty catalogue, registered callback wins.
