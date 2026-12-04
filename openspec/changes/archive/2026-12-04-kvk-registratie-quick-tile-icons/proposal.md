# kvk registratie quick tiles draw the board's glyphs

## Why
Board kvk/LpStart draws three "Snel naar" tiles with other glyphs than live: Werkvoorraad is three lines (live: a
bulleted list), Afspraken balie a plain calendar (live: a calendar with a person), Tarieven 2026 a currency sign with a
vertical stroke (live: the euro sign).

## What changes
KvK config only: in the kvk-boards seed those three tiles take the closest Material Design glyph (text, calendar blank
outline, currency usd). No code change; the links widget already draws any SVG path.
