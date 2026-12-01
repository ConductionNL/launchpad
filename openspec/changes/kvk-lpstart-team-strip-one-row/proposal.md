# Proposal: kvk-lpstart-team-strip-one-row

## Why
compdiff kvk-LpStart flags the team strip "Team registratie Utrecht": its title 2.9px low (titleInsetTop 31.4 vs 28.5) and a rule over its body the board does not draw.

## What changes
Seed data only: the kvk registratie team strip placement sets `--cn-widget-header-pad-top: 17px` and `--cn-widget-body-rule-width: 0` in `styleConfig.cssVars` (properties added to the kvk set by thematiq #2503, defaults 20px / 1px). No code change; other placements and demos are untouched.
