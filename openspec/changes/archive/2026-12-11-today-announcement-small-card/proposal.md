# Proposal: today-announcement-small-card

## Why

Board LpToday (zuiddrecht, top right) draws the Woo announcement as a small card: an Announcement chip with the author
and time, a 17px title, the text, and a read row with Read, the x, the deadline and Open. Live, the placement used the
full display's announcement card, whose deadline takes a line of its own; at 1920px the three-row card is 186px high,
so the read row sat 11px below the card's edge and was cut off: a reader on Today could not confirm the announcement
there (found live 11 Dec on NC 34.0.7 + PostgreSQL 16).

## What changes

- The single display (REQ-ANN-014) gets `content.cardSize: "small"` (REQ-ANN-016): no Required chip, a 17px title,
  "Read" and "Open", no "check and x both count as read" note, an 8px rhythm. It fits a three-row card with its read
  row.
- zuiddrecht seed: Today's announcement placement uses `display: "single"` with `cardSize: "small"` on category
  Announcement (the first one, as before).

## Impact

`AnnouncementFeatureCard.vue` (prop `small`), `AnnouncementsWidget.vue`, `src/styles/workspace.css`,
`data/demo-seed/zuiddrecht-boards.json`. No new strings (Read and Open exist).
