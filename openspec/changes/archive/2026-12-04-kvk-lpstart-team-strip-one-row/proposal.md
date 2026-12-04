# Proposal: kvk-lpstart-team-strip-one-row

## Why
compdiff kvk-LpStart flags the team strip "Team registratie Utrecht": its title 2.9px low (titleInsetTop 31.4 vs 28.5) and a rule over its body the board does not draw.

## What changes
Seed data only: the kvk registratie team strip placement sets `--cn-widget-header-pad-top: 17px` and `--cn-widget-body-rule-width: 0` in `styleConfig.cssVars` (properties added to the kvk set by thematiq #2503, defaults 20px / 1px). No code change; other placements and demos are untouched.

## Follow-up (measured)
kvk-demo#9 at launchpad 68e970e measured the title 10.5px high (titleInsetTop 18 vs 28.5: `showActions: false` had already
removed the action row the first fit compensated for) and one header action short (the board's "weekstart om 09:30 in
kamer 3.08" link). The strip now pads 27.5px at the top and carries that link as its `headerLink`.
