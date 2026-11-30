# Tasks: announcements-compact-display

- [x] 1. The Announcements widget reads `content.display` (`full` default, `compact`) and draws the compact list as
      LpIntranet draws "Nieuws": title 15 px semibold, a 13 px muted line with the category and the publication day,
      rows 10 px top and bottom under a rule, a row opens the view (REQ-ANN-010, REQ-ANN-011). Verify: Jest on the
      widget in both displays.
- [x] 2. The widget's settings form offers the display choice (Full, Compact). Verify: Jest on the form's emitted
      content.
- [x] 3. Demo seed: the LpIntranet and Gemeente Duin "Nieuws" placements compact on zuiddrecht.nl / gemeenteduin.nl,
      a seed announcement may carry `publishedDaysAgo`, and the fourth item "Afvalkalender 2027 staat online". Verify:
      the seed loads; compdiff pairs the Nieuws card on LpIntranet at 1920.
