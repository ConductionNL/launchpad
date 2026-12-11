# Tasks: announcement-single-display

- [ ] 1. AnnouncementsWidget display `single` (`content.announcement`, else the newest listed item) drawing
  `AnnouncementFeatureCard`; a manager's confirmed count from the receipt counts endpoint. Vitest:
  `AnnouncementsWidget.single.spec.js` (REQ-ANN-014)
- [ ] 2. AnnouncementsWidgetForm keeps `single` and `announcement`. Vitest in the same file (REQ-ANN-014)
- [ ] 3. zuiddrecht seed: the intranet's Woo card is the announcements widget, display `single`, framed, no title row,
  no widget acknowledgement; strings in every shipped language. PHPUnit: `DemoSeedServiceTest` (REQ-ANN-015)
- [ ] 4. Live: NC 34 + PostgreSQL 16, zuiddrecht seed, hanneke's intranet shows the card with both chips, the 20px title,
  the foot row with the confirmed count; compdiff LpIntranet card pairs
