# A bar list on a filtering dashboard draws as LpDemoDrilldown

## Why

LpDemoDrilldown draws four bar lists that filter each other. Each card has a
line "Totaal 50.000 meldingen" over its rows, 32px rows with 18px bars, the
chosen row bold with a darker bar, and a caption under a rule. Live, the
chart host does not pass these options on, so the cards show none of it
(REVIEW-LAUNCHPAD 67, round r5: Drilldown 6/14).

## What changes

- The chart host passes `barListFilter`, `barListTotal` and `footnote` to
  CnChartWidget (nextcloud-vue#2580 adds the first two).
- The drilldown showcase sets them on its four bar lists, and Gemeenten shows
  its ten largest municipalities, as the board draws.

Depends on the nextcloud-vue release that carries #2580.
