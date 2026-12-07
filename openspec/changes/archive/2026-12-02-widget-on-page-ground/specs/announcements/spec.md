## ADDED Requirements

### Requirement: REQ-ANN-012 The announcements widget can show cards

With `content.display` `cards` the announcements widget SHALL show one card per announcement in a row of
`content.columns` (1 to 6, default 3), each with its category, title and lede, and a card SHALL open the
announcement's view. It shows no category filter and no read row.

#### Scenario: Three news cards
- **GIVEN** three announcements reach the reader and the widget has `display` "cards"
- **WHEN** the dashboard renders
- **THEN** three cards stand side by side, each with category, title and lede
- **AND** clicking a card opens that announcement
