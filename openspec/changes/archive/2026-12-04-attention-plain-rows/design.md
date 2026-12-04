# Design

- The row stays one `<a>` (keyboard and screen reader behaviour unchanged); only its colours change.
- Theme sheets win with `a:not(#header a)…{color:…!important}`, which carries an id in its specificity. The rules use the
  same two `:not(#attention-a):not(#attention-b)` the widget already uses for its action button, plus `!important`.
- The note is read by WidgetWrapper, so every widget type can use it, not only the attention widget. A note a widget
  reports wins, so live counts are never hidden behind a fixed text.
