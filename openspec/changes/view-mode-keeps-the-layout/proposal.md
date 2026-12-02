# Proposal: view-mode-keeps-the-layout

## Why

Opening a dashboard changed it. Outside edit mode the grid still reports layout changes (a card with `content.sizeToContent` taking its content's height, packing), and the workspace stored every report through `updatePlacements`. On a dashboard with readers each store writes a new, unpublished version, so the owner and every editor see "You are working in a draft. Colleagues only see this dashboard once you publish." on a page they only opened, and the authored layout drifts (a card's stored height follows whatever it measured on that viewer's screen).

Measured live (launchpad live lane, 2 Dec 2026; NC 34 + PostgreSQL, launchpad development 4e979185, kvk-boards seed): one view of kvk/Dashboard (demo-kcc) by esmee.vos sent two `PUT /api/dashboard/{id}` with placements and added four versions (21 -> 25; one noted "Widget nc-widget resized"); bas.wolters (group kvk-kcc, add_only) did the same. The draft bar showed for both. "Recente bestanden" was stored at height 7 instead of the seed's 5.

## What changes

The workspace stores a layout the grid reports only in edit mode. In view mode the report is ignored: the grid keeps showing what it measured, nothing is written.

## Scope

`Views.vue` only (`onGridLayoutChange` between the grid's `layoutChange` and the store). Edit mode, keyboard moves, the move panel and every other placement write are unchanged.
