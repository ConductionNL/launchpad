# Tasks

- [x] `widgetSubscriptions.js`: `changeMatches`, `subscribeToSources` (folds bursts, forgets cached counts)
- [x] `tileCount.js`: `forgetTileCounts(change)`
- [x] `attentionFeed.js`: `loadAttentionFeed` returns the pairs it read (`read`)
- [x] TodayFirstWidget and AttentionWidget subscribe on mount, unsubscribe on unmount, reread quietly
- [x] Vitest: `widgetSubscriptions.spec.js`; `TodayFirstWidget.spec.js` (ticked task leaves the rows and the sentence
  recounts; an unrelated change and an unmounted card read nothing)
- [x] nextcloud-vue: `CnObjectListWidget` and the stats block follow `cn:objects-changed` for their own pair (nextcloud-vue#3655)
- [x] Banner and Klanttickets stat count the same thing: template v24 / seed v22 read `awaiting_customer` too, repair step
  `CountOpenTicketsInSeededTodaySummary` for installed boards (check on a seeded instance still open)
- [ ] Laptop: on the Vandaag board tick a task in Mijn taken; it leaves Vandaag eerst and the sentence recounts
