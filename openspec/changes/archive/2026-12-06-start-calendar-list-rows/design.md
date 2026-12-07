# Design

Reuses two shipped options instead of a new one: the calendar widget's `list` agenda layout and the header link
placement. The time column width and colour are already custom properties of the list layout; the gap and the time
font are not, so they go in the Start dashboard's own customCss, scoped by the sanitiser to that dashboard's region and
weighted with `:not(#lp-start-card)` like the other Start rules. No other dashboard or demo changes.
