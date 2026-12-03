# Proposal: kvk-registratie-team-strip-badges

## Why
Board kvk/LpStart draws the "Team registratie Utrecht" strip with nine 38px initials badges: SV, YD, IB, MH, PK, TA,
NE, LG, RH (Sanne first, Ruud last). Measurement kvk 20261203-0813 flags all eight paired badges at 34px (medium) and
finds NE missing while three other colleagues show instead.

## What changes
kvk-boards seed only (configuration, no code):
- `--cn-people-avatars-size: 38px` on the team strip (nextcloud-vue CnPeopleWidget, default 34px unchanged).
- `content.order` names the board's nine in the board's order and `limit` 9 shows exactly them
  (CnPeopleWidget `content.order`, nextcloud-vue 2.305.0 which launchpad already locks). The presence line keeps
  counting everyone loaded.
