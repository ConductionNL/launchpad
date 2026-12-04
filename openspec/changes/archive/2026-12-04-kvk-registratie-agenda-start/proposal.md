# kvk registratie: Agenda start times, no second heading, no team menu

## Why
Board kvk/LpStart: the Agenda shows a 46px start time column (compdiff first row inset 117 vs 81: the live agenda is
nextcloud-vue CnCalendarWidget, whose `agendaLayout: "list"` draws a 96px time range); Vandaag eerst has one heading
(the card's), and the team strip has no overflow menu. Found by run 15 of lane KD2 (launchpad #2939, superseded by
#2940 for the widget part).

## What changes
`data/demo-seed/kvk-boards.json`, registratie page only: Agenda `agendaLayout: "start"`; Vandaag eerst drops
`content.title`; Team registratie Utrecht `showActions: false`. Data only.
