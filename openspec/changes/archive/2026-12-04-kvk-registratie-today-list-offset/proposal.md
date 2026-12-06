# The registratie start page: "Vandaag eerst" opens its list at the board's distance under the title

## Why
compdiff kvk-LpStart 20261202-2158: the first row of "Vandaag eerst" starts 40px under its title (board 25px), while
"Mijn werkvoorraad" and "Agenda" on the same row already measure 25px. The attention list adds its own row padding and
a taller title line, and `--cn-widget-header-gap` cannot go below 0. The first row's title reads #000 (board #343434).
The attention widget has no per-placement knob for either.

## What changes
- AttentionWidget, `layout: "list"`: the list reads `--cn-attention-list-offset-top` as its top margin (default 0px,
  today's position; negative moves it up).
- AttentionWidget, `plainRows`: the row title colour reads `--cn-attention-title-color` first, then the existing
  `--launchpad-attention-title-color`, then `--color-main-text` (today's chain unchanged when unset).
- `data/demo-seed/kvk-boards.json`, "Vandaag eerst": `--cn-attention-list-offset-top: -15px` and
  `--cn-attention-title-color` on the kvk default text token.

Zuiddrecht, La Frankendesk and the other kvk dashboards are unchanged: both variables are unset there.
