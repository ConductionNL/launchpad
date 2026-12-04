# Proposal: seed-filters-use-resolvable-tokens

## Why

The Zuiddrecht demo's "dossiq · Deadlines, due this week" tile filtered on
`plannedEndDate: "@thisWeek"`. Neither nextcloud-vue's filter tokens nor
OpenRegister know `@thisWeek`, so the literal string went to the aggregation
endpoint and the tile always counted 0; the demo cases carry `deadline`, not
`plannedEndDate`. Because the token was not resolvable the tile also could not
join the page's shared count batch and sent its own aggregation request.

## What

The tile counts open cases with a `deadline` from today up to seven days ahead
(`{gte: "@today", lte: "@today+7d"}`, the same window the KvK boards use for
"deze week af"). A unit test holds every `@`-token in every shipped seed's
filters against the tokens nextcloud-vue resolves.
