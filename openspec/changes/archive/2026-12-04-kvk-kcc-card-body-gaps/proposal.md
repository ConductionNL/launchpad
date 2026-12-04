# Proposal: kvk-kcc-card-body-gaps

## Why
compdiff kvk-Dashboard (reports/kvk/20261202-2158, launchpad 5add1cf): content.gapBelowTitle Nieuws van KVK 25.7 vs 30.8, Mail 25.8 vs 30.8, Recente bestanden 23.8 vs 30.8 (three high flags).

## What changes
Seed data only: those three placements of the kvk `kcc` page set `--cn-widget-header-gap` (thematiq kvk.css, default 8px) in `styleConfig.cssVars`: 13px, 13px and 15px. The same mechanism the kcc Agenda (14px) and the registratie cards already use. No code; other placements and demos unchanged.
