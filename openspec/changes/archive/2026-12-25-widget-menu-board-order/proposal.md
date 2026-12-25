# Widget menu follows the board order

## Why

The ⋯ menu on a Launchpad card held only Documentation, Report a bug and Hide for
me. The WidgetChrome board (design-system `screens-src/conduction/WidgetChrome.dc.html`
and its build map) asks for the widget's own actions first, then Refresh, then Hide,
then the help items. Mijn taken sets `content.addPlacement: "menu"`, yet its
"Nieuwe taak" never reached the menu, because Launchpad draws its own reader menu
outside CnWidgetWrapper and nothing relayed the widget's menu actions to it.
Story: ConductionNL/nextcloud-vue#3663.

## What changes

- The reader menu lists, in this order: the actions the widget hands up
  (`cnWidgetMenuActions`, such as an object list's Add), Refresh, Hide for me
  (where allowed), one separator, Documentation, Request a feature, Report a bug.
- Refresh is offered on every card, not only on the people widget.
- A new `WidgetMenuActionsRelay` provides `cnWidgetMenuActions` around the widget
  renderer and hands the list to the reader menu.
- REQ-WDG-050 is brought in line with the code: in view mode every card shows the
  menu for every reader (Ruben, 20 Dec 2026, "widgets are missing their ⋯"); a
  tile, the title widget, the today-first hero and the export render show none.
  The living text still said a card without a reader action shows no menu.

## Out of scope

- "Widget aanpassen" (configure) in view mode: a reader often may not edit the
  dashboard, so where it leads needs a decision first. It stays in the edit menu.
- thematiq's own widget hover rule.
