# Tasks: announcement-single-display

- [x] 1. AnnouncementsWidget display `single` (`content.announcement`, else the newest listed item) drawing
  `AnnouncementFeatureCard`; a manager's confirmed count from the receipt counts endpoint. Vitest:
  `AnnouncementsWidget.single.spec.js` (REQ-ANN-014)
- [x] 2. AnnouncementsWidgetForm keeps `single` and `announcement`. Vitest in the same file (REQ-ANN-014)
- [x] 3. zuiddrecht seed: the intranet's Woo card is the announcements widget, display `single`, framed, no title row,
  no widget acknowledgement; strings in every shipped language. PHPUnit: `DemoSeedServiceTest` (REQ-ANN-015)
- [x] 4. Live: NC 34 + PostgreSQL 16, zuiddrecht seed, hanneke's intranet shows the card with both chips, the 20px title,
  the foot row with the confirmed count; compdiff LpIntranet card pairs
   Done 11 Dec (NC 34.0.7 + PostgreSQL 16, php -S, thematiq main 2d4c8ab with `theme:set zuiddrecht --sync-core`,
   launchpad:demo:load --seed zuiddrecht-boards --retire-showcases, accounts en): compdiff LpIntranet (1920, as
   communicatie) pairs the Woo card with 0 flags, crop mismatch 2.3% (11 Dec round: 2 flags, 8.1%), board 8 -> 7 flagged
   components; LpIntranet1440 pairs it with 0 flags, 3.2%, board 8 -> 3 flagged. As kees (reader): the card shows the
   deadline and "check and x both count as read", no count, no Manage, no receipt-counts request; I have read this ->
   Read, kept after reload. As sanne: the x hides it and after reload the card shows "No announcements". The confirmed
   count stays out for communicatie on this seed: it is an announcement editor but does not hold the delegated
   announcements setting the receipt-counts endpoint asks for (queued as a question; the count itself is pinned by
   Vitest). Not drawn: the board's "24 likes, 6 comments and follow: in the announcement itself" line.
