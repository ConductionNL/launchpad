# Tasks: showcase-boards-on-the-pitch

- [x] 1. Icon-only tiles fill their cell on a desktop, square on a phone, 48 px glyph (REQ-ICT-001). Verify: the
      tiles e2e reads the tile against its cell; showcase pixel rounds at 1920 and 1440 pair every tile.
- [x] 2. The title widget on its cell's edge outside edit mode, title and line 4 px apart (LpVandaag, LpDemo).
      Verify: compdiff titleX 28 on every LpDemo board.
- [x] 3. The grid 20 px under the top bar on a desktop; a text card's first line 10 px under its title. Verify:
      compdiff card y and text-card gapBelowTitle on De Bron.
