# Tasks: La Frankendesk start page as board LpToday

- [x] 1.1 Proposal, design and the demo-seed delta.
- [x] 2.1 `frankendesk-boards.json` dashboard `today` follows board LpToday on 48 columns.
- [x] 2.2 `frankendesk-boards.nl.json`: new texts in Dutch, unused ones removed.
- [x] 3.1 Seed checks: no overlapping placements, no stale translation keys, no em dash.
- [x] 3.2 compdiff on the La Frankendesk demo once it builds launchpad at the merge commit. (done-launchpad 2026-12-04: compdiff frankendesk-LpToday on a sandbox La Frankendesk stack, NC 34.0.6 + PostgreSQL 16, launchpad development ec729b27 + this band fix, thematiq ec29225, dossiq 45e9158d, OpenRegister main 9d1dc0ba, workspace-demo frankendesk seed without Mail/Talk/Deck/Euro-Office: 11 high / 4 medium against the baseline 12 / 4. The band, figures and the three card rows pair with the board, with pageHeader titleX 112/112 and titleY 124.8/124. Left for follow-ups: heading weight 600 vs 700 (thematiq frankendesk set), figure value line-height 28.6 vs 32.5, Vandaag eerst row insets, the Mijn zaken status summary, Nieuws/Element/Documenten card spacing, and the In behandeling pill colours (dossiq))
- [x] The wiki maintenance notice leaves the seed: board LpToday draws no banner over the greeting band.
- [x] Dutch overlay maps the new names and channels to themselves; seed tests follow the frame title of Vandaag eerst.
