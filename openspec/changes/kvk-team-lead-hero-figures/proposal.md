# Proposal: kvk-team-lead-hero-figures

## Why

Board kvk/LpTeamLead opens with one greeting band: the date line, "Goedemorgen, Ruud" as the heading and the team's figures at the right of the same band. The seed drew a header titled "Mijn team" and a second row of four stat widgets under it.

## What changes

- The teamleider page's header widget becomes the board's band: `greeting` as heading, the date line above it, `plain`, and the four stat widgets moved into its `figures` (nextcloud-vue `CnHeaderWidget` `content.figures`, released in 2.277.0, already in the launchpad lock via #2897). Every row below moves up two grid rows.
- `kvk-boards.en.json`: the dropped labels "Dossiq · Zaken", "Dossiq · Termijnen" and "Dossiq · Doorlooptijd" removed; the captions keep their entries.

Seed data only; no PHP or JS changes.
