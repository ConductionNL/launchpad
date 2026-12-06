# Design
One list constant `CARRIED_LAYOUT_KEYS` in `TitlePlacementService`; the conversion copies a key when its value is
an int or a finite float. The ranges stay in the renderer (`TitleWidget.vue` insetStyle) and the first-paint shell
(`FirstPaintTitleHeading`), which already ignore values outside them.
