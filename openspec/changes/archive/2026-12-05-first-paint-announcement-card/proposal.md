# Proposal: the first-paint shell draws the announcement card

## Why

Board LpToday (Zuiddrecht Today, launchpad#3504 / #3508) carries one announcement in the announcement frame
(`content.frame: "announcement"`). The shell draws that frame as rows of grey bars, so the mounted card's body (three
lines of text, the largest text on the first screen) is a new largest contentful paint inside `<main>` at ~820-930 ms
on the reference stack. The page's first useful content moved from the shell's paint (~280 ms on 4 Dec) to that card,
and the workspace no longer meets REQ-FPS-007 (first useful content <= 300 ms).

## What changes

- For a placement that wears the announcement frame and shows its list in full without a toolbar, the shell draws
  the first announcement the mounted widget will show (category chip, title, body, in the card's sizes), taken from
  the reads the page already carries (`/api/announcements`, `/api/announcements/read-state`; WorkspaceApiReads).
- The mounted card then paints the same box, so the page's first useful content stays the shell's paint.
- No new request, no new data: the shell applies the widget's own filter (no notices, not closed by the reader, the
  placement's category, its excluded categories).
