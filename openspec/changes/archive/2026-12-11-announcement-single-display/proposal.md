# Proposal: announcement-single-display

## Why

Board LpIntranet (zuiddrecht, also LpIntranet1440) draws "Nieuwe werkwijze Woo-verzoeken vanaf 1 november" as one
announcement card across eight columns: an Announcement chip, a Required chip, the author and time, a 20px title, the
full text, and a foot row under a rule with "I have read this", the x, the deadline with how many colleagues confirmed,
Open announcement and, for a manager, Manage. The zuiddrecht seed places it as a text widget with a widget
acknowledgement, so the live card has no chips, no author line, a 17px title and no confirmed count (compdiff round of
11 Dec: LpIntranet title 20 vs 17 px, title inset 50 vs 17). The coordinator decided on 8 Dec 2026 16:21:38Z (decision
4, delegated by Ruben): a single-announcement display option on the announcements widget, seeded on the intranet in
place of the text widget.

## What changes

- Announcements widget: a fourth display `single` (REQ-ANN-014). It shows one announcement: the one named by
  `content.announcement` (a uuid), else the newest one the placement would list. It draws the board's announcement card.
  A manager sees how many of the announcement's readers confirmed it; a reader does not (the counts stay manager data,
  REQ-ANN-008). The x still hides it for that reader.
- The widget form keeps `single` and the named announcement when they are set, as it keeps `cards`; it does not offer
  them yet.
- zuiddrecht seed: the intranet's Woo text widget becomes an announcements placement with display `single` naming the
  seeded Woo announcement, framed as an announcement, without its own title row; the announcement's own read
  confirmation replaces the widget acknowledgement.

## What does not change

The `full`, `compact` and `cards` displays, the read state API, the receipt counts endpoint and who may call it. Today's
announcement card. No new endpoint.

## Impact

- `src/components/Widgets/Renderers/AnnouncementsWidget.vue`, new `src/components/Announcements/AnnouncementFeatureCard.vue`,
  `AnnouncementsWidgetForm.vue`, `src/styles/workspace.css` (the framed card's inset).
- `data/demo-seed/zuiddrecht-boards.json` (+ nl strings).
- l10n: four new strings.
