# Proposal: kvk-team-lead-card-looks

## Summary

The kvk team lead page (board kvk/LpTeamLead) gives three widgets their own
card look through `styleConfig.cssVars`: "Termijnen in gevaar" draws a red top
line, "Team vandaag" and "Agenda" draw a 1px hairline card with 8px corners and
an 18px title. Every other widget keeps the kvk set's card.

## Motivation

compdiff on kvk-demo#6 (launchpad 812bbd4) flags these three cards on border
colour, border width, corner radius and title size. The board draws them that
way; the set draws every widget alike.

## Scope

Seed data only (`data/demo-seed/kvk-boards.json`, the teamleider block).
Renders once launchpad's lock carries nextcloud-vue #2626 (styleConfig.cssVars)
and thematiq #2441 (the kvk set reads the properties). Before that the
properties are set and nothing reads them, so the page is unchanged.
