# A placement can carry its own title icon

## Why
Board kvk/Dashboard draws an icon left of every card title ("Mijn werk", "Vragen van het KCC", "Agenda", ...). A
launchpad card only showed the icon of its widget type's catalogue entry (`iconUrl`/`iconClass`), the same for every
placement of that type, and most types have none.

## What changes
- `content.titleIcon` on a placement: the dashboard icon convention (a registry key such as `Calendar`, a URL, or an SVG
  path), rendered with `CnDashboardIcon` (18px) in `CnWidgetWrapper`'s `title-icon` slot, left of the title.
  Without it nothing changes.
- `data/demo-seed/kvk-boards.json`, page `kcc`: Briefcase, MessageTextOutline, Calendar, Bullhorn, Email, FolderOutline.
- The tile around the icon (32px, subtle fill) is the token set's business (thematiq kvk set).
