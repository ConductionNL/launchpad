# Design

- `titleContent()` keeps a non-blank string `kindText`, so an edit in the title form does not drop it.
- `TitleWidget.kindLabel` returns the trimmed `kindText` when the subline is `description` and the title is more than
  one row; otherwise the computed `dashboardKindText()`. The icon stays the computed one.
- `kindText` joins the title's translatable paths (`lib/widget-text-paths.json`, `widgetRegistry`), so the seed's Dutch
  file translates it like `dateLineContext`.
- Seed: a `title` placement at gridY 0, two rows, `subline: description`, greeting/date/week off; every other placement
  of the dashboard moves down two rows (the same shift the server's ensure() would have made).
