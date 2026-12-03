# kvk team strip texts: presence wording and the team lead before the weekstart link

## Why
Board kvk/LpStart's team strip reads "Team registratie Utrecht · 11 collega's, 9 aanwezig · [avatars] · Ruud Hofstede is
teamleider · weekstart om 09:30 in kamer 3.08" (only the last part a link). Live it says "Weekstart om 09:30 in kamer
3.08" and "0 van 11 aanwezig".

## What changes
- WidgetWrapper hands `content.headerLink.lead` (reader's language) to CnWidgetWrapper, which draws it as text right
  before the header link (nextcloud-vue #2673). Without `lead` the link object is unchanged.
- Seed (registratie "Team registratie Utrecht"): `presenceSummaryText: "{total} collega's, {present} aanwezig"`
  (nextcloud-vue #2672), headerLink label "weekstart om 09:30 in kamer 3.08" with lead "Ruud Hofstede is teamleider · ";
  English strings follow.
Both library options apply once launchpad's lock carries a nextcloud-vue release with #2672 and #2673.
