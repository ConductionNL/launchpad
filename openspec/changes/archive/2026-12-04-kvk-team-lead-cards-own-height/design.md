# Design
`content.sizeToContent` is the generic launchpad placement option (openspec `cards-own-height`,
`size-to-content-cards-pack-up`): outside edit mode the grid sizes the cell to its content and packs cards upward.
Both charts are `bar-list` charts, which are HTML lists with a natural height, so they measure correctly. The title
band keeps its rows. No shared code changes, so Zuiddrecht and La Frankendesk are untouched.
