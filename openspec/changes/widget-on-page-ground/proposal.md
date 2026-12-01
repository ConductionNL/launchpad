# A widget on the page ground, and announcements as cards

## Why
Board kvk/LpStart draws "Nieuws van KVK" and "Werkinstructies" as headings on the page ground with their items as
cards below them, not as titled widget cards. compdiff (kvk-demo#9) reported both as extra titled cards and the
board's article cards as missing. Launchpad had no way to take a card widget off its frame while keeping its title,
and the announcements widget had no card display.

## What changes
- A placement's `styleConfig.surface: 'ground'` draws the widget without its card frame and body padding; the title
  (and its header link) stays, aligned with the card edge. Generic: any widget type, any dashboard.
- The announcements widget gets `content.display: 'cards'`: one card per announcement side by side
  (`content.columns`, 1 to 6, default 3), a picture band with the category, then title and lede; the card opens the
  announcement's view. The accent line under each card is `--launchpad-announcement-card-accent`, falling back to the
  primary colour, so a theme sets it.
- Configuration for the kvk story follows in the seed once this is merged.

Not offered in the widget form yet: 'cards' is kept when set in the content, the form shows Normal and Compact (a new
label needs all 37 locales).
