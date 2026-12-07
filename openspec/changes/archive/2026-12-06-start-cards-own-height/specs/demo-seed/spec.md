# Delta for demo-seed

## ADDED Requirements

### Requirement: The zuiddrecht Start dashboard's cards keep the height of their content
Every card of the zuiddrecht seed's Start dashboard below the title and the section headings MUST set
`content.sizeToContent: true`.

#### Scenario: The cards are seeded to keep their own height
- GIVEN the zuiddrecht-boards seed is loaded
- WHEN the Start dashboard's attention, stat, calendar, recent-work and announcements placements are read
- THEN each content has `sizeToContent` true
