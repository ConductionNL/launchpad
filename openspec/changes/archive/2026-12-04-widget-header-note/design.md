# Design: widget-header-note

Generic channel, no widget-specific code: any registry widget that emits `header` `{ note }` gets the note. Drawn in
CnWidgetWrapper's `#actions` slot so it sits at the header's right like the board's meta text.
