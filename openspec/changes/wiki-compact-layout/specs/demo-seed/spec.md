# Delta for demo-seed

## ADDED Requirements

### Requirement: Today's wiki is compact
The zuiddrecht seed's Today Wiki placement SHALL set `layout: 'compact'`, `recentTitle: 'Recently viewed'` and
`headerNote: 'XWiki · Zuiddrecht knowledge base'`.

#### Scenario: Seeded Today
- GIVEN the zuiddrecht-boards seed is loaded
- THEN the Today dashboard's `wiki-pages` placement carries `layout` `compact` and `recentTitle` `Recently viewed`
