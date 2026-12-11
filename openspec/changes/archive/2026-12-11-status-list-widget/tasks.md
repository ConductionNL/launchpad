# Tasks
- [x] StatusListWidget renderer (rows, note, tone pill, link, empty state)
- [x] StatusListWidgetForm (rows with label/note/value/colour, add/remove, link)
- [x] Registry, lib/widget-types.json, lib/widget-text-paths.json, widgetSamples
- [x] Vitest: renderer, form, registry completeness, text paths, miniatures
- [x] Seed: management Compliance and Security and access as status lists; Dutch strings
- [x] e2e status-list-widget.spec.ts: rows, tone pills, link (live with the branch bundle)
  - 1/1 on Nextcloud 34.0.7 + PostgreSQL 16, 11 Dec 2026
- [x] Live: demo:load on a rig, the management dashboard shows both lists
  - compdiff LpManagement 1920: Compliance and Security and access pair, 1 flag each (gap below the title 21.2 vs 19 px). On an UPGRADED install a shipped group widget rule seeded before this type exists does not list it (BroadenShippedGroupWidgetRules only widens rules that still hold the original base list), so the lists stay hidden there until the rule allows status-list; on the rig the rule was widened by hand. Follow-up for the coordinator.
