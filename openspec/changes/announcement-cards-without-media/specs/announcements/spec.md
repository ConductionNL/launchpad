## ADDED Requirements

### Requirement: News cards can drop their picture band

The announcements widget with `display: 'cards'` SHALL draw a picture band with the category chip on each card unless
`content.cardMedia` is `false`. With `cardMedia: false` a card SHALL show the category chip, title, lede and the
publish day in its body, without a picture band.

#### Scenario: Default cards keep the picture band

- **GIVEN** an announcements widget with `display: 'cards'` and no `cardMedia`
- **WHEN** it renders
- **THEN** every card opens with the picture band holding the category chip

#### Scenario: Cards without a picture band

- **GIVEN** an announcements widget with `display: 'cards'` and `cardMedia: false`
- **WHEN** it renders
- **THEN** no card has a picture band
- **AND** each card shows its category chip above the title and its publish day under the lede
