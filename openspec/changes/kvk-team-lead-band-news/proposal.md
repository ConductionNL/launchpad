# The team lead band and news match the board

## Why
compdiff kvk-LpTeamLead 20261202-1038 (launchpad 6d20a12) still flags 7 high:
- "Nieuws van KVK" (`styleConfig.surface: 'ground'`) still draws a 1px hairline frame with 8px corners around its two
  cards. The board look's card rule (`.cn-look-board ... .cn-widget-wrapper--nc-dashboard`) outranks the library's
  borderless frame. The frame pairs with the board's first card, so both live cards and the board's second card stay
  unpaired (4 high).
- The greeting band: `content.inlineInset` has no effect, because `workspace.css` sets `padding: 0` on the title outside
  edit mode (title x 104, board 112). The figure tiles stay at their 128px minimum and wrap every caption onto two or
  three lines (tiles 120px high, board 92), which drops the band text 10px too high (y 125, board 135). The board has a
  fifth tile, "afspraken balie vandaag" (3 high: band card, "3,4" tile, page header).

## What changes
- workspace.css: a ground widget outside edit mode draws no frame in the board look either (border 0, radius 0,
  transparent). `surface: 'ground'` is used only by kvk placements.
- workspace.css: the title keeps `padding-inline: var(--lp-title-inline-padding, 0)`; without `inlineInset` that is 0,
  as today.
- TitleWidget: `content.figureLinesOneLine: true` keeps each figure's caption and note on one line, so a tile is as
  wide as its longest line. Default off.
- `data/demo-seed/kvk-boards.json`, dashboard `teamleider`: `inlineInset` 8 (now effective; x 112),
  `figureLinesOneLine`, `--cn-header-figure-min-width: 156px` (board tiles 156 to 173px), and the fifth figure: today's
  Pipelinq `appointmentBooking`s (confirmed, pending deposit or completed), in KVK's action violet.

Zuiddrecht and La Frankendesk are unchanged: no seed of theirs uses `surface: 'ground'`, `inlineInset` or
`figureLinesOneLine`.
