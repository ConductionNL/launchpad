# The team lead start page follows the board's vertical rhythm

## Why
compdiff kvk-LpTeamLead 20261202-0756 (launchpad 0e38710): the "Termijnen in gevaar" card is 388px high and cuts its
sixth row (board 473), the chart row is 320px (board 499), so everything under it sits 280px higher than the board and
the two news cards do not pair. The greeting band text starts at x 104 (board 112). The board's news ledes are one
sentence each ("Een opgave zonder aanvulling gaat na de termijn naar de Minister van Financiën."), while the same
announcements carry a longer body that board kvk/LpStart shows in full.

## What changes
- AnnouncementsWidget: `content.ledeFirstSentence: true` shows only the first sentence of a card's lede (display
  `cards`). Default off: every other placement keeps the whole body.
- TitleWidget: `content.inlineInset` (px, 0 to 64) sets the inline inset of the text and figures through
  `--lp-title-inline-padding`; default the stylesheet's 8px.
- `data/demo-seed/kvk-boards.json`, dashboard `teamleider`: charts 8 rows high (y 369, board 383), "Termijnen in gevaar"
  at row 12 and 7 rows high (y 913, board 906; room for six rows), the bottom row at row 19 and 7 rows high (y 1389,
  board 1403), title `inlineInset: 16` (x 112), news `ledeFirstSentence: true`.

Zuiddrecht, La Frankendesk and the other kvk dashboards are unchanged: both options default to today's behaviour.
- Follow-up: "Termijnen in gevaar" shows the board's "KVK-nummer" column after "Onderneming", from the case's
  `initiatorSourceId` (Dossiq: the initiator's number in its source, the KvK-nummer for a company).
