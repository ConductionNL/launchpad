# Design

Every widget and every seed key used here already exists: `section-heading`, `links` (CnLinksWidget: `sections`, `columns`, `linkLayout`,
`showSectionTitles`, `openInNewTab`), `announcements` (launchpad's announcements widget, filtered by target group), the
seed's `announcements` list (DemoSeedContent::seedAnnouncements, `publishedDaysAgo`, `targetGroups`) and `text`.

The icons are MDI path data (outline variants), as the seed's other links use, so they do not depend on an icon
registry. Announcement authors are cast accounts (`ruud.hofstede`, a seed user, since the integrity test requires every author to be one) because the author is a user id.

Placements keep their grid positions: the board's column proportions (1.2/1/1, 2/1) and its full-bleed hero are a matter
for the grid and the kvk layout settings, measured with compdiff once lane PX's job runs.
