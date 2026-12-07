# Figures beside the title widget

## Why
Board kvk/LpStart opens with a band: the date line, the greeting as the heading and four figures to the right. The seed
drew it with a header widget, but every dashboard holds a title widget (REQ-TTL-002): the seed loader stored one
above the band ("Vandaag", 28px), and compdiff measured that title instead of the greeting (kvk-demo#9 probe:
`.lp-title-widget__title` 28px grey above the header widget's 40px greeting).

## What changes
- Title widget `content.figures` (the header widget's figure shape): drawn at the right of the title through
  CnHeaderWidget's figure tiles, bottom-aligned, not on a one-row title. Without the key nothing changes.
- `titleContent` keeps `figures`, so the title's edit form does not drop them.
- `lib/widget-text-paths.json`: the title's `figures[].label` and `figures[].caption` are translatable.
- kvk seed, `registratie`: the header widget becomes the title widget (`heading: 'greeting'`, date line, no subline,
  the four figures), 48 wide, 3 rows. The kvk set's band (thematiq #2437) is keyed on the figure tiles and follows.
