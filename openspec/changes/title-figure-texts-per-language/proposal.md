# The title widget's figure labels and captions resolve per language

## Why
The server lists `figures[].label` and `figures[].caption` as reader texts of the `title` widget
(`lib/widget-text-paths.json`), so a seed or an editor stores them as language maps. The frontend registry entry of
`title` did not list them, so the page passed the map on unresolved and the stat tile drew no caption. On the kvk
team lead and registratie start pages every figure in the greeting band lost its caption ("open zaken", ...).

## What changes
- The `title` registry entry declares `figures[].label` and `figures[].caption` translatable, as the server does.
- The text-path parity test also covers `title`, so the two lists cannot drift again.

No new option: a figure that has a caption now shows it, in every demo, which is what its configuration asks.
