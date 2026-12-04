# Design
- The when label: same day and a time → the locale's HH:MM; same day without a time (date-only string, or midnight)
  → "today" (existing catalogue key); another day → day and short month. Invalid or missing → ''.
- Generic: the field name is configuration; nothing knows cases or deadlines.
