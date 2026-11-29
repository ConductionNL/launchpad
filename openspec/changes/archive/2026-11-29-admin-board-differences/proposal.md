---
kind: spec
depends_on: []
chain: []
---

# Proposal: admin-board-differences

## Why

Review item 73 (29 November 2026): the admin tabs still differ from boards `LpBeheerDelen`, `LpBeheerOnderhoud`,
`LpBeheerBeveiliging` and `LpBeheerAnalyse`, and the boards are canon. Order of groups shows only the group, not the
dashboard the group gets. The Health card shows one badge where the board draws four figures. The imports are bare file
inputs where the board draws drop zones. The add forms on Security stack their fields. Embed tokens and App catalogue
are lists or carry other columns than drawn. The analytics period is a select where the board draws radios. A blocked
external image says why on the workspace only; on a share link, a kiosk screen and an embed it is a broken image.

## What changes

- admin-settings: REQ-ASET-025 (group dashboard name, endpoint returns it), REQ-ASET-026 (Health figures endpoint),
  REQ-ASET-027 (drop zones), REQ-ASET-028 (two fields side by side), REQ-ASET-029 (tables), REQ-ASET-030 (period
  radios).
- prometheus-metrics: REQ-PROM-011 modified to the board's Health card.
- image-widget: REQ-IMG-006 modified: every page that renders a dashboard carries `imageSites`.
- initial-state-contract: REQ-INIT-013, the reader page (share link, start page, kiosk, embed) with key `imageSites`.

## Impact

`GET /api/admin/groups` gains `dashboards`; `GET /api/admin/health` is new (admin only). No data changes.
