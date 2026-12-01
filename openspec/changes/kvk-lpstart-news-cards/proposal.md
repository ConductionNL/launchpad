# The kvk registratie page: news and work instructions on the page ground

## Why
Board kvk/LpStart draws "Nieuws van KVK" as a heading on the page ground over three article cards, and
"Werkinstructies" as a heading over stacked link cards; its card links ("Dossiq", "Open agenda") sit in the card
header. The seed drew both sections as titled widget cards and put the agenda link in the footer.

## What changes (data only, `data/demo-seed/kvk-boards.json`, dashboard `registratie`)
- "Nieuws van KVK": announcements with `styleConfig.surface: 'ground'`, `display: 'cards'`, 3 columns, header link
  "Alle berichten" (launchpad #2911).
- "Werkinstructies": a `links` widget on the ground, `card-row` layout in one column, the four instructions as label
  plus description, header link "Alle instructies" (replaces the markdown text widget).
- "Mijn werkvoorraad" and "Agenda": header link placement `header` (launchpad #2904).
- `lib/widget-text-paths.json`: `headerLink.label` is translatable on `announcements` and `links`.
- English strings for the new texts; the stale markdown text removed.
