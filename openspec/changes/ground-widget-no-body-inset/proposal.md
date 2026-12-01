# Proposal: ground-widget-no-body-inset

## Why
Board kvk/LpTeamLead draws the two "Nieuws van KVK" article cards across the full 392px column. Live they were
355px wide, 18px in from each side: on the board look (`.cn-look-board`) launchpad pads every card body
`0 18px 12px`, and that rule outranks CnWidgetWrapper's `flush`, so a widget on the page ground
(`styleConfig.surface: 'ground'`, REQ-WDG-055: no body padding) still got an inset. The article chip was 25.5px
high instead of 21px because it inherited the card's line height.

## What changes
- workspace.css: a widget on the ground draws no inline body padding on the board look (outside edit mode).
- AnnouncementsWidget: the card chip uses its own (normal) line height.

Generic: applies to any ground placement and any announcement card. Today only the kvk seed places widgets on the
ground or announcements as cards, so Zuiddrecht and La Frankendesk do not change.
