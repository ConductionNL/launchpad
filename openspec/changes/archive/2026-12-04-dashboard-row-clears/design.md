# Design

`Views.gridLayout` already marks view-mode items from placement content (`fitRows`, `sizeToContent`). `clear` follows the same pattern: the key lives in the placement's `content` JSON (persisted and seeded as is), and the grid item gets `clear: true` only outside edit mode, so dragging in edit mode is unaffected. Placement and locking of clear items is the grid's (nextcloud-vue `placeClearRows`, `gs-locked` outside edit mode), available in the pinned ^2.294.1.
