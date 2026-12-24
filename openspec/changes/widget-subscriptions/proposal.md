# Widgets follow the data they show

## Why
Ruben, 23 Dec 2026, Vandaag board on cloud.conduction.nl (launchpad 1.2.0-beta.20): ticking a task as done in
"Mijn taken" leaves it in "Vandaag eerst" and in the banner's count until the page is reloaded. Each widget reads its
own data once and only refreshes itself. The write is already announced: nextcloud-vue's object list sends
`cn:objects-changed` (`dispatchObjectsChanged`) after every row check, edit, create and delete. Nobody on the board
listens for it, and the tile counts behind the banner are cached for a minute, so even a reread would reuse the old
number.

## What changes
- `src/services/widgetSubscriptions.js`: one subscription for every widget type. A widget subscribes with the register
  and schema pairs it reads; a `cn:objects-changed` naming one of them makes it read again. A burst of changes folds
  into one more read after the running one. The cached tile counts of the changed pair are forgotten first
  (`forgetTileCounts` in `tileCount.js`), so the reread asks the server.
- `loadAttentionFeed` returns `read`: the register and schema pairs it counted, including the apps' own declared
  sources, so a feed widget knows what to follow.
- The today-first hero (Vandaag eerst, its rows and its summary sentence) and the attention widget subscribe on mount
  and unsubscribe on unmount. A reread keeps the rows on screen until the new ones arrive.
- A widget that shows a source it gets no events for (a Nextcloud dashboard widget, mail, calendar) keeps its current
  refresh.

## Next steps (not in this change)
- nextcloud-vue: `CnObjectListWidget` and the register-backed stats block follow `cn:objects-changed` for their own
  register and schema, so a second list of the same schema (Klanttickets beside Mijn taken) updates too. Today they
  answer only the page-wide `cn:page:refresh`.
- Changes made outside the board (another tab, another user): notify_push or the widget's existing refresh interval,
  feeding the same subscription.
- The banner's "0 klanttickets die op jou wachten" next to a Klanttickets stat showing 1: the two count with different
  filters in the seeded `conduction` template. One shared count definition needs a template change and a check on a
  seeded instance.

## ADRs
004 (frontend), 017 (component composition), 022 (apps consume OpenRegister abstractions: the change signal is the
library's, not a launchpad copy).

Refs: widget-subscriptions-1223 (pool lane).
