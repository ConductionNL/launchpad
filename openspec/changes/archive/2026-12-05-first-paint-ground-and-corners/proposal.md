# Proposal: first-paint-ground-and-corners

## Why

Ruben (4 Dec): the loading page ("Widgets worden geladen") must look like the loaded dashboard in every house style.
The first-paint shell drew its region on `--color-background-hover` (grey) and its cards with 12px corners, while the
mounted app draws the page on CnAppRoot's page ground (`--nldesign-component-content-surface-background-color`, falling
back to the same grey) and a house style can square the cards and give them a top line (kvk: square, 4px orange line;
rijkshuisstijl: square). So in those styles the page jumped from grey and rounded to white and square at hand-over.

## What

- The shell's region draws the page ground the mounted app root draws (`pageGround`): the same token chain, so it
  follows the house style and keeps today's grey where a style names no content surface.
- The shell's card reads two CSS options a house style may set, defaults unchanged:
  `--lp-first-paint-card-radius` (default `12px`) and `--lp-first-paint-card-accent` (the card's top border, default
  the card's own 1px frame). thematiq sets them per set (kvk: `0px` and `4px solid` highlight; rijkshuisstijl: `0px`).
- The skeleton bones and their animation are the per-layout placeholders already merged (#3254, nextcloud-vue
  #2767/#2769/#2770); this change does not add a second skeleton system.
