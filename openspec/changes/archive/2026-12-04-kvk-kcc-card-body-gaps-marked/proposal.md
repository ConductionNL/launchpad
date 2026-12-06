# Proposal: kvk-kcc-card-body-gaps-marked

## Why
compdiff kvk-Dashboard (reports/kvk/20261203-0634, launchpad 383a045): with the marked row layouts (#3126, #3128) the
second-row cards now open their body too low: content.gapBelowTitle Nieuws van KVK 34.7 vs 30.8 and Recente bestanden
34.7 vs 30.8 (two high flags); Mail 32.7 vs 30.8 (under the flag threshold).

## What changes
Seed data only: the `--cn-widget-header-gap` values of the kvk `kcc` Nieuws van KVK, Mail and Recente bestanden
placements go from 13/13/15px to 9/11/11px. No code; other placements and demos unchanged.
