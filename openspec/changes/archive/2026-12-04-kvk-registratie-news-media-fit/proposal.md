# The registratie start page: news card image height, cards that keep their content's height

## Why
compdiff kvk-LpStart 20261202-2158 (launchpad 5add1cf): the three Nieuws van KVK cards draw a 150px image band (board
174px, content.insetTop 121 vs 145); the team strip is 116px high with its row 48px below the top (board 76px, 28.5px);
the fourth Werkinstructies card is cut off; the greeting sits at y 148.7 (board 135); the 'nieuw' pill text is black
(board #343434). The announcement card's image band has a fixed height with no way to set it per placement.

## What changes
- AnnouncementsWidget cards: the image band height reads `--cn-announcements-card-media-height` (default 150px, today's
  value). A placement sets it through `styleConfig.cssVars` (CnWidgetWrapper passes `--cn-*` names only).
- `data/demo-seed/kvk-boards.json`, dashboard `registratie`: Nieuws `--cn-announcements-card-media-height: 174px` and
  `sizeToContent`; Werkinstructies `sizeToContent` and `--cn-links-widget-badge-color` on the kvk default text token;
  team strip `sizeToContent`; title `blockOffset` -12 to -26.

Zuiddrecht, La Frankendesk and the other kvk dashboards are unchanged: the variable defaults to today's 150px.
