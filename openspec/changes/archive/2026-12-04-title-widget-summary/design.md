# Design

- One translated template per sentence, not a list of parts, so a language can reorder it; verb agreement lives in the
  per-count `one` / `other` forms (same contract as CnHeaderWidget `content.summary`).
- Counts as a list (`counts[]` with `name`) so the widget text paths (`summary.counts[].one`) can declare them; the
  path syntax has no map wildcard. A map keyed by name is still accepted when read.
- Reuses `resolveTileCount` rather than nextcloud-vue's internal `sharedListTotal` (not exported).
- 16px, weight 300, main text colour, as the board draws it; `--lp-title-summary-size` lets a token set change the size.
- The edit form does not offer the summary yet; a seeded summary stays until the title is edited.
