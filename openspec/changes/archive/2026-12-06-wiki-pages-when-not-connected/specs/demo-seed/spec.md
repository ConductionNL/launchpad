# Delta for demo-seed

## ADDED Requirements

### Requirement: The zuiddrecht Today Wiki shows the board's pages without a wiki
The zuiddrecht seed's Today dashboard Wiki placement MUST set `pagesWhenNotConnected` with three favourites and three
recently viewed pages (board LpToday), each translated in the nl strings.

#### Scenario: The pages are seeded
- GIVEN the zuiddrecht-boards seed is loaded
- WHEN the Today dashboard's wiki-pages placement is read
- THEN its content has three favourites and three recent pages
