# Design: announcement-card-category-in-meta

One computed `categoryInMeta` (`content.cardCategory === 'meta'`) gates both chip elements and prefixes the category
in `cardMeta()`. The meta line's visibility condition gains `|| categoryInMeta`, so the category never disappears on a
card with a picture band. No CSS change: the meta line keeps its existing style. Named by what it does (where the
category goes), not by a demo.
