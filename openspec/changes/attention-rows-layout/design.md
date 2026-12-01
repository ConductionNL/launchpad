# Design

- The when value is formatted in the browser from the record field: today with a time → `HH:MM`; today without a time
  (a date-only value or midnight) → "today" (nl "vandaag", existing string); any other day → day and short month in the
  user's language, a trailing period dropped ("3 dec").
- Urgency colours the when column, not a left border: the board has no coloured edge on these rows.
- The row is one anchor so the whole row is clickable, as on the board; the severity stays spoken through the existing
  screen-reader prefix.
