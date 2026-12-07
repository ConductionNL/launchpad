# Proposal: kvk-team-lead-presence-gap

## Why
Since "9 van 11 aanwezig" moved into the Team vandaag title row (launchpad #2936, nextcloud-vue 2.284.0), the header
row is taller, and compdiff (kvk-demo run 46654071029) measures Team vandaag's first row 30.6px under its title
against the board's 22.

## What changes
Seed data only: the teamleider "Team vandaag" placement sets `--cn-widget-header-gap` to 9px (was 18px; 18 - 8.6).
Other cards and demos untouched.
