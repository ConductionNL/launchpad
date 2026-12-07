# The kvk story's role pages are where the cast starts

## Why

Ruben (1 Dec 2026, lane KD extension): the start pages of the kvk story must match the boards LpStart
(registratiemedewerker) and LpTeamLead (team lead) pixel for pixel. The seed `kvk-boards` writes them, but a
registratiemedewerker never sees hers: the cast's primary group resolves to `kvk-medewerkers` (or the `default`
sentinel), so the default template or the organisation's Vandaag page wins over the group dashboard of
`kvk-registratie` (REQ-DASH-018 steps 1b-5). The measurement of 1 Dec 06:30 UTC showed every cast member on the same
Vandaag page.

## What changes

- Data only: `data/demo-seed/kvk-boards.json` names the cast members who have a role page and makes that page their
  chosen start dashboard with the seed's existing `defaultFor` key: the registratie page for `sanne.verhoeven` and
  `yusuf.demir`, the KCC page for `esmee.vos` and `bas.wolters` (the team page already names `ruud.hofstede`).
- They are listed under `users` because the seed's integrity check requires every `defaultFor` user to be one of the
  seed's users; `"accounts": "existing"` keeps the load from creating or changing them.

No PHP or JS changes; nothing names the story outside its data file.
