# Proposal: kvk-lpstart-hero-figures

## Why

Board kvk/LpStart opens with one greeting band: the date line, "Goedemorgen, Sanne" as the heading and four figures at the right of the same band. The seed drew a header with the title "Vandaag" and a second row of four stat widgets under it.

## What changes

- The registratie page's header widget becomes the board's band: `greeting` as heading, the date line above it, `plain`, and the four stat widgets moved into its `figures` (nextcloud-vue `CnHeaderWidget` `content.figures`, nextcloud-vue PR #2620). Every row below moves up two grid rows.
- The server declares the header's `figures[].label` and `figures[].caption` translatable (`lib/widget-text-paths.json`), as the library does, so a figure's caption is written per language.
- `@conduction/nextcloud-vue` lock bumped to the release that carries `figures`.
