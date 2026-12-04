# Proposal: kvk-kcc-marked-rows

## Why
Coordinator fixes from compdiff kvk-Dashboard (reports/kvk/20261202-2158): Recente bestanden shows thumbnails that render
as broken images, and Mail shows initial avatars. The board draws both lists as a petrol bar, a one-line title and a grey
meta line.

## What changes
Seed data only: the kvk `kcc` Mail and Recente bestanden placements set `content.itemLayout: "marked"` (nextcloud-vue
CnNcWidgetWidget, #2697) and `--cn-nc-widget-item-mark-color` to the kvk accent token with the primary colour as fallback.
No code; other placements and demos unchanged. Takes effect with the nextcloud-vue release that carries #2697.
