# Proposal: widget-header-note

## Why
Board kvk/LpTeamLead shows "9 van 11 aanwezig" right of the "Team vandaag" title. nextcloud-vue CnPeopleWidget can now
hand that count to the card header (`presenceSummaryPlacement: 'header'`, nextcloud-vue #2633) through its `header`
event (`{ note }`, the shape CnMapWidget already emits), but launchpad drops a widget's `header` event, so the count
stays over the list (compdiff gapBelowTitle 11.6 vs 22, first row inset 272 vs 23).

## What changes
- WidgetRenderer forwards a registry widget's `header` event; WidgetWrapper keeps its `note` and draws it in the card
  header's actions area, right of the title and before the header link, 13px in the muted text colour. '' or a
  malformed payload clears it. Widgets that never emit `header` look as before.
- kvk-boards seed, teamleider "Team vandaag": `presenceSummaryPlacement: "header"` (takes effect once the lock has a
  nextcloud-vue release with #2633; until then the count stays over the list).
