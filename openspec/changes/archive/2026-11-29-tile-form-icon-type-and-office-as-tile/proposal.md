---
kind: code
depends_on: []
chain: []
---

# Proposal: tile-form-icon-type-and-office-as-tile

## Why

Ruben's review of 29 Nov 2026 (REVIEW-LAUNCHPAD items 34 and 35):

- The Add widget dialog had an Office kind and an "Office tiles" card next to "App or link tile". An office tile is an
  App or link tile: the same "New ..." tiles are already rows in the tile form's app list (REQ-APPTILE-004). Two ways
  to add the same thing is one too many.
- Edit from a link tile's right-click menu opened the generic widget window with the shared library's tile form: a free
  Icon box next to an unrelated "Icon type" select, and under it a second Appearance block (Show title, Custom title,
  another Icon). The tile's own pencil already opened the tile form drawn on board LpTegelBewerken.
- The tile form's icon offered "Choose an icon" and "Upload another icon" side by side with no way to give an address.

## What changes

- The Add widget dialog has no Office kind and no "Office tiles" card. Office "New ..." tiles are added through the App
  or link tile form, where they are listed as before. Placed office tiles are App or link tiles already (`tile`
  placements inside a container), so they keep their ids and need no migration.
- Edit from the right-click menu opens the tile form for every tile, the same form as the pencil.
- The tile form's icon starts with "Icon type": Icon, URL or File. Icon shows the icon set picker, URL an address field,
  File the file chooser. The form opens on the type the stored icon has.
- The tile form is titled "Set up widget: App or link tile" with the "<group> · <dashboard>" line above it as kicker
  (board LpWidgetInstellen).

## Not in this change

- A link type 'file' (a tile that opens an existing document). The "New ..." tiles keep their `create` link type.
