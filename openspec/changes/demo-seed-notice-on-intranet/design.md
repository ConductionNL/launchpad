# Design

The notice keeps its uuid, texts, level and dismissibility; only `targetGroups` changes from `[]` to `["communicatie"]`.
Announcement targeting (REQ-ANN) already hides an announcement from readers outside its groups, so no code is needed.

Alternative considered: a per-notice dashboard scope (show a notice on chosen dashboards only). That needs a migration
and an editor field for one demo difference; targeting the group the intranet board is drawn for gives the same result
with existing behaviour.
