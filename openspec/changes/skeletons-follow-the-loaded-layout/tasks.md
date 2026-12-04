# Tasks: skeletons-follow-the-loaded-layout

- [x] 1. `byContent` rules in `first-paint-kinds.json`, read by `FirstPaintShell::kindOf` / `contentShape` and `contentPlaceholder` / `placementPlaceholder`; `KINDS`, `PLACEHOLDER_SHAPES` and `FirstPaintPlaceholder::markup` know `dated`, `marked`, `timed`; fixture cases for both resolvers
- [x] 2. `AttentionWidget` waits in `dated` (list) or `rows` while it asks the apps; `WeatherWidget` and `LiveTileWidget` wait as a counter instead of a spinner (Zuiddrecht hero band); a content-picked list carries its limit (at most 6) as the count
- [x] 3. Lock bump to nextcloud-vue 2.312.0-dev.6, carrying #2763, #2765, #2767, #2769, #2770 and #2773; `lib/Service/widget-placeholder.css` copied from it
- [x] 4. Live: NC 34 + PostgreSQL 16, KVK seed, scripts blocked (server first paint) and data held back (mounted cards): dated / marked / timed rows, figure bones, no spinner
