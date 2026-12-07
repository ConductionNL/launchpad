# Design

- The option is read only when `searchWikiPages` answers `state: 'not-connected'`. `unavailable` (no OpenRegister)
  keeps its own line: an administrator must still see that OpenRegister is missing.
- Pages without a title are dropped; at most `limit` per list. `meta` is shown as the row detail (where a connected
  page shows its space); `url`, when set, makes the row a link. The `space` filter does not apply to these pages.
- Favourites read and saved for a connected wiki are not touched; starring an example page does not save.
