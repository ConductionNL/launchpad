## ADDED Requirements

### Requirement: A news card can name its category in the meta line

With `content.cardCategory: "meta"` the announcements widget SHALL draw no category chip on a card and SHALL start the
card's meta line with the category, followed by the day (and the author under `cardMetaAuthor`), with or without a
picture band. Without the option, or with `"chip"`, the category SHALL stay in its chip as before.

#### Scenario: Default keeps the chip

- **GIVEN** a cards placement with `cardMedia: false` and no `cardCategory`
- **WHEN** an item in category "Facilitair" renders
- **THEN** the card shows a "Facilitair" chip and its meta line shows the day only

#### Scenario: The category opens the meta line

- **GIVEN** a cards placement with `cardCategory: "meta"`
- **WHEN** an item in category "Communicatie" published on 25 November renders
- **THEN** the card shows no chip
- **AND** its meta line reads "Communicatie · 25 november"
