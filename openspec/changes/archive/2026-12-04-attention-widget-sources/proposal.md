# The attention widget can carry its own sources

## Why
Board kvk/LpStart fills "Vandaag eerst" for Sanne with her case due in three days, among others. The widget only
reads what apps declare in `appinfo/attention.json`, and Dossiq declares one item: cases past their deadline or ending
today. Sanne has none, so the card shows its empty state (compdiff kvk-LpStart: no attention rows at all). Adding a
"due this week" item to Dossiq's own file would change "Vandaag eerst" on every instance, Zuiddrecht and
La Frankendesk included.

## What changes
- AttentionWidget `content.sources`: a list of attention sources the widget itself declares, in the shape of an
  `attention.json` item plus `appId` (the app that owns the records and the link) and an optional `appName`. They are
  checked by the same rules (id, texts, severity, op, value, flat filter, a link path inside the app), counted after the
  apps' own sources, and an invalid one is named as failed like an invalid app declaration. Their texts are written in
  the page's language and are not translated.
- kvk-boards seed, registratie page: "Vandaag eerst" adds Dossiq "Termijn deze week" (assignee @me, deadline from
  tomorrow up to a week, earliest first), next to Dossiq's own "past deadline".

Default unchanged: a widget without `content.sources` reads the apps' declarations only (Zuiddrecht, La Frankendesk
untouched).
