# Proposal: kvk-team-lead-band-wrap

## Why
Board kvk/LpTeamLead draws the greeting band 1440x280 with its figure cards wrapped under the greeting text (the board's
flex row wraps at 1216px content width; "3,4" sits at x 282, second card of the second row). The live teamleider band
keeps the figures beside the text in a 3-row title widget: compdiff (kvk-demo run 46646216698) reports the band card and
the pageHeader missing and an extra 550x38 untitled box at 755,383. The registratie band had the same flags and lost
them with `figuresWrap` (#2927).

## What changes
Seed data only (kvk-boards.json, teamleider): the title widget sets `content.figuresWrap: true` and grows from
gridHeight 3 to 4; the cards below move down one row. The doorlooptijd figure caption reads "werkdagen doorlooptijd" as
on the board (English seed string renamed with it). No code change; other demos and pages untouched.
