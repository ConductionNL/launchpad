# Proposal: Today shows the Woo announcement as the boards' announcement card

## Why
Board LpToday (zuiddrecht and baarn) draws the "New way of working for Woo requests from 1 November" item in the top
right as an announcement card: an "Announcement" chip, title, text, and a read row with Read, the x, "before Friday ·
128 of 164 confirmed" and Open. The zuiddrecht seed placed it as a text widget with a mandatory acknowledgement, so the
live page covers it with the blocking "Acknowledgement required" prompt and adds a "1 item to acknowledge" pill to the
title row (compdiff zuiddrecht-baarn 20261204-1306). The same announcement also showed in the News list, which the
board does not draw there.

## What changes
- Announcements widget: a generic `content.showFilter` (default true). False hides the full display's toolbar (the
  category filter and Manage), so a placement fixed on one category reads as the card alone.
- Demo seed: an announcement may carry `requiresConfirmation` and `confirmBeforeDays` (deadline as a day offset).
- zuiddrecht seed: the Woo announcement gets the board's full text, category "Announcement", a read confirmation due
  in 4 days. Today's top right slot becomes an announcements widget on that category (limit 1, no filter, no title);
  Today's News excludes the category. The intranet keeps its acknowledgement widget (board LpIntranet1440).

## Impact
Default behaviour unchanged (showFilter defaults to true; seed fields are optional). Zuiddrecht and the Baarn style read
the same seed and both move toward the same LpToday board.
