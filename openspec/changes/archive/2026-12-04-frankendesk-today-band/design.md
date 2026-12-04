# Design

- The `title` widget with `figures` and `summary` is the configuration the kvk seed already uses for the
  same band; no new widget option.
- The board shows four figures (appointments, cases, documents waiting, unread chat). Only cases and
  deadlines have a count source in OpenRegister, so the seed shows those two; `hideWhenUnavailable`
  hides a figure whose source is missing.
